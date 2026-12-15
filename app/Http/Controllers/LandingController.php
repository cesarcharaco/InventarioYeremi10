<?php

namespace App\Http\Controllers;

use App\Models\Insumos;
use App\Models\Categoria;
use Illuminate\Http\Request;
use App\Models\LandingCarousel;

class LandingController extends Controller
{
    private function baseQuery()
    {
        return Insumos::query()
            ->where('estado', 'En Venta')
            ->with([
                'categoria',
                'fotos' => fn ($q) => $q->orderByDesc('es_principal')->orderBy('id'),
            ])
            ->withSum([
                'existencias as stock_disponible' => fn ($q) => $q->where('estado_local', 'Disponible'),
            ], 'cantidad');
    }

    public function index()
    {
        $slides = LandingCarousel::with(['insumo.fotos', 'foto'])
            ->where('activo', true)
            ->whereHas('insumo', fn ($q) => $q->where('estado', 'En Venta'))
            ->orderBy('orden')
            ->take(10)
            ->get();

        $destacados = $this->baseQuery()
            ->whereHas('fotos')
            ->latest('id')
            ->take(8)
            ->get();

        $categorias = Categoria::whereHas('insumos', fn ($q) => $q->where('estado', 'En Venta'))
            ->orderBy('categoria')
            ->get();

        return view('landing.index', compact('slides', 'destacados', 'categorias'));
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
                'precio_asc'  => $query->orderBy('precio_venta_usd'),
                'precio_desc' => $query->orderByDesc('precio_venta_usd'),
                default       => $query->latest('id'),
            };

            $productos = $query->paginate(12)->withQueryString();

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
            'fotos' => fn ($q) => $q->orderByDesc('es_principal')->orderBy('id'),
        ]);

        $stock = $insumo->existencias()->where('estado_local', 'Disponible')->sum('cantidad');

        $relacionados = $this->baseQuery()
            ->where('categoria_id', $insumo->categoria_id)
            ->where('id', '!=', $insumo->id)
            ->whereHas('fotos')
            ->take(4)
            ->get();

        return view('landing.show', compact('insumo', 'stock', 'relacionados'));
    }
}