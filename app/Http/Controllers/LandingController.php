<?php

namespace App\Http\Controllers;

use App\Models\Insumos;
use App\Models\Categoria;
use Illuminate\Http\Request;
use App\Models\LandingCarousel;
use App\Models\PromocionRegla;
use App\Services\PrecioService;
use Carbon\Carbon;

class LandingController extends Controller
{
    private function baseQuery()
    {
        return Insumos::query()
            ->where('estado', 'En Venta')
            ->with([
                'categoria',
                'ajusteVigente',
                'fotos' => fn ($q) => $q->orderByDesc('es_principal')->orderBy('id'),
                'existencias' => fn ($q) => $q->where('estado_local', 'Disponible')->where('cantidad', '>', 0),
            ])
            ->withSum([
                'existencias as stock_disponible' => fn ($q) => $q->where('estado_local', 'Disponible'),
            ], 'cantidad');
    }

    /**
     * Expresión SQL del precio de lista (base + ajuste vigente),
     * para ordenar el catálogo igual que el precio que se muestra.
     */
    private function precioListaSql(): string
    {
        return "GREATEST(insumos.precio_venta_usd, COALESCE((
                    SELECT ROUND(CASE a.tipo
                        WHEN 'porcentaje'   THEN insumos.precio_venta_usd * (1 + a.valor / 100)
                        WHEN 'monto'        THEN insumos.precio_venta_usd + a.valor
                        WHEN 'precio_final' THEN a.valor
                    END, 2)
                    FROM insumo_ajustes_precio a
                    WHERE a.insumo_id = insumos.id AND a.activo = 1
                    ORDER BY a.id DESC
                    LIMIT 1
                ), insumos.precio_venta_usd))";
    }

    public function index()
    {
        $slides = LandingCarousel::with([
                'insumo.fotos',
                'insumo.categoria',
                'insumo.ajusteVigente',
                'insumo.existencias' => fn ($q) => $q->where('estado_local', 'Disponible')->where('cantidad', '>', 0),
                'foto',
            ])
            ->where('activo', true)
            ->whereHas('insumo', fn ($q) => $q->where('estado', 'En Venta'))
            ->orderBy('orden')
            ->take(10)
            ->get();

        $this->conPromos($slides->pluck('insumo')->filter());

        $destacados = $this->baseQuery()
            ->whereHas('fotos')
            ->latest('id')
            ->take(8)
            ->get();
        $this->conPromos($destacados);

        $promociones = $this->productosEnPromocion(8);

        $categorias = Categoria::whereHas('insumos', fn ($q) => $q->where('estado', 'En Venta'))
            ->orderBy('categoria')
            ->get();

        return view('landing.index', compact('slides', 'destacados', 'promociones', 'categorias'));
    }

    public function catalogo(Request $request)
    {
        $query = $this->baseQuery()
            ->where('estado', 'En Venta')
            ->whereHas('fotos')
            ->whereHas('existencias', function ($q) {
                $q->where('estado_local', 'Disponible')
                  ->where('cantidad', '>', 0);
            })
            ->having('stock_disponible', '>', 0);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function ($w) use ($q) {
                $w->where('producto', 'like', "%{$q}%")
                  ->orWhere('serial', 'like', "%{$q}%")
                  ->orWhere('descripcion', 'like', "%{$q}%");
            });
        }

        if ($request->filled('categoria')) {
            $query->where('categoria_id', $request->categoria);
        }

        if ($request->get('disponible') === '1') {
            $query->having('stock_disponible', '>', 0);
        }

        match ($request->get('orden', 'recientes')) {
            'precio_asc'  => $query->orderByRaw($this->precioListaSql() . ' ASC')->orderBy('insumos.id'),
            'precio_desc' => $query->orderByRaw($this->precioListaSql() . ' DESC')->orderBy('insumos.id'),
            default       => $query->latest('id'),
        };

        $productos = $query->paginate(12)->withQueryString();
        $this->conPromos($productos->getCollection());
        if ($request->ajax() || $request->wantsJson()) {
            $cardsHtml = '';

            foreach ($productos as $producto) {
                $cardsHtml .= view('landing.partials.card', ['producto' => $producto])->render();
            }

            return response()->json([
                'html'       => $cardsHtml,
                'pagination' => (string) $productos->links(),
                'total'      => $productos->total(),
                'count'      => $productos->count(),
            ]);
        }

        $categorias = Categoria::whereHas('insumos', function ($q) {
            $q->where('estado', 'En Venta')
              ->whereHas('fotos')
              ->whereHas('existencias', function ($sub) {
                  $sub->where('estado_local', 'Disponible')
                      ->where('cantidad', '>', 0);
              });
        })->orderBy('categoria')->get();

        return view('landing.catalogo', compact('productos', 'categorias'));
    }

    public function show(Insumos $insumo)
    {
        abort_unless($insumo->estado === 'En Venta', 404);

        $insumo->load([
            'categoria',
            'modeloVenta',
            'ajusteVigente',
            'fotos' => fn ($q) => $q->orderByDesc('es_principal')->orderBy('id'),
            'existencias' => fn ($q) => $q->where('estado_local', 'Disponible')->where('cantidad', '>', 0),
        ]);

        $stock = $insumo->existencias()->where('estado_local', 'Disponible')->sum('cantidad');

        $this->conPromos(collect([$insumo]));

        $relacionados = $this->baseQuery()
            ->where('categoria_id', $insumo->categoria_id)
            ->where('id', '!=', $insumo->id)
            ->whereHas('fotos')
            ->take(4)
            ->get();

        $this->conPromos($relacionados);
        return view('landing.show', compact('insumo', 'stock', 'relacionados'));
    }

    private function reglasVigentes()
    {
        $hoy = Carbon::today();

        return PromocionRegla::with('local:id,nombre')
            ->where('activo', 1)
            ->whereDate('fecha_inicio', '<=', $hoy)
            ->whereDate('fecha_fin', '>=', $hoy)
            ->whereHas('local', fn ($q) => $q->where('tipo', 'LOCAL'))
            ->get();
    }

    /**
     * Adjunta a cada producto el precio de lista (base + ajuste) y las promociones
     * vigentes por local, solo en los locales donde hay stock disponible.
     * Los precios en Bs se calculan con la tasa BCV, igual que la caja.
     */
    private function conPromos($productos, $reglas = null)
    {
        $reglas = $reglas ?? $this->reglasVigentes();
        $tasa   = (float) bcv_rate('USD');

        return $productos->each(function ($p) use ($reglas, $tasa) {
            $localesConStock = $p->existencias->pluck('id_local')->map(fn ($v) => (int) $v)->all();

            $promos = $reglas->filter(function ($r) use ($p, $localesConStock) {
                if (!in_array((int) $r->local_id, $localesConStock, true)) {
                    return false;
                }
                return ($r->alcance === 'insumo'    && (int) $r->referencia_id === (int) $p->id)
                    || ($r->alcance === 'categoria' && (int) $r->referencia_id === (int) $p->categoria_id);
            })->map(fn ($r) => [
                'local' => optional($r->local)->nombre ?? 'Local',
                'pct'   => (float) $r->porcentaje_descuento,
                'hasta' => $r->fecha_fin,
            ])->sortByDesc('pct')->values();

            $max = (float) ($promos->max('pct') ?? 0);

            $base   = (float) $p->precio_venta_usd;
            $ajuste = $p->ajusteVigente;
            $lista  = PrecioService::lista($base, optional($ajuste)->tipo, optional($ajuste)->valor);
            $oferta = round($lista - ($lista * $max / 100), 2);

            $p->promos             = $promos;
            $p->promo_pct          = $max;
            $p->precio_lista_usd   = $lista;
            $p->precio_lista_bs    = $tasa > 0
                ? round($lista * $tasa, 2)
                : (($lista == $base && $p->precio_venta_bs) ? (float) $p->precio_venta_bs : null);
            $p->precio_oferta_usd  = $oferta;
            $p->precio_oferta_bs   = $tasa > 0 ? round($oferta * $tasa, 2) : null;
        });
    }

    private function productosEnPromocion(int $limite = 8)
    {
        $reglas = $this->reglasVigentes();
        if ($reglas->isEmpty()) {
            return collect();
        }

        $insumoIds = $reglas->where('alcance', 'insumo')->pluck('referencia_id')->unique()->values();
        $catIds    = $reglas->where('alcance', 'categoria')->pluck('referencia_id')->unique()->values();

        $productos = $this->baseQuery()
            ->whereHas('fotos')
            ->whereHas('existencias', fn ($q) => $q->where('estado_local', 'Disponible')->where('cantidad', '>', 0))
            ->where(function ($q) use ($insumoIds, $catIds) {
                $q->whereIn('id', $insumoIds)->orWhereIn('categoria_id', $catIds);
            })
            ->get();

        return $this->conPromos($productos, $reglas)
            ->filter(fn ($p) => $p->promos->isNotEmpty())
            ->sortByDesc('promo_pct')
            ->take($limite)
            ->values();
    }
}