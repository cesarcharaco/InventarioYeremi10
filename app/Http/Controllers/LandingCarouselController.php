<?php

namespace App\Http\Controllers;

use App\Models\Insumos;
use App\Models\LandingCarousel;
use Illuminate\Http\Request;

class LandingCarouselController extends Controller
{
    public function index()
    {
        $slides = LandingCarousel::with(['insumo', 'foto'])->orderBy('orden')->get();
        return view('admin.landing.carrusel', compact('slides'));
    }

    public function buscar(Request $request)
    {
        $q = trim($request->get('q', ''));
        $excluir = LandingCarousel::pluck('insumo_id')->toArray();

        $insumos = Insumos::where('estado', 'En Venta')
            ->whereHas('fotos')
            ->whereNotIn('id', $excluir)
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($x) use ($q) {
                    $x->where('producto', 'like', "%{$q}%")
                      ->orWhere('serial', 'like', "%{$q}%");
                });
            })
            ->orderBy('producto')
            ->take(12)
            ->get(['id', 'producto', 'descripcion', 'serial', 'precio_venta_usd']);

        return response()->json($insumos);
    }

    public function insumo(Insumos $insumo)
    {
        $insumo->load([
            'fotos' => fn ($q) => $q->orderByDesc('es_principal')->orderBy('id'),
            'categoria',
        ]);

        return response()->json([
            'id' => $insumo->id,
            'producto' => $insumo->producto,
            'descripcion' => $insumo->descripcion,
            'serial' => $insumo->serial,
            'categoria' => optional($insumo->categoria)->categoria,
            'precio' => number_format($insumo->precio_venta_usd, 2),
            'fotos' => $insumo->fotos->map(fn ($f) => [
                'id' => $f->id,
                'thumb' => $f->thumb,
                'large' => $f->large,
                'es_principal' => (bool) $f->es_principal,
            ]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.insumo_id' => 'required|exists:insumos,id',
            'items.*.foto_id' => 'nullable|exists:insumo_fotos,id',
            'items.*.titulo' => 'nullable|string|max:150',
            'items.*.subtitulo' => 'nullable|string|max:200',
        ]);

        if (LandingCarousel::count() + count($data['items']) > 10) {
            return response()->json([
                'message' => 'El carrusel admite un máximo de 10 diapositivas.',
            ], 422);
        }

        $orden = (int) LandingCarousel::max('orden');

        foreach ($data['items'] as $item) {
            $orden++;
            LandingCarousel::firstOrCreate(
                ['insumo_id' => $item['insumo_id']],
                [
                    'foto_id' => $item['foto_id'] ?? null,
                    'titulo' => $item['titulo'] ?? null,
                    'subtitulo' => $item['subtitulo'] ?? null,
                    'orden' => $orden,
                    'activo' => true,
                ]
            );
        }

        return response()->json(['success' => true]);
    }

    public function destroy(LandingCarousel $slide)
    {
        $slide->delete();
        return response()->json(['success' => true]);
    }

    public function toggle(LandingCarousel $slide)
    {
        $slide->activo = ! $slide->activo;
        $slide->save();
        return response()->json(['activo' => $slide->activo]);
    }

    public function reordenar(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array'])['ids'];
        foreach ($ids as $i => $id) {
            LandingCarousel::where('id', $id)->update(['orden' => $i + 1]);
        }
        return response()->json(['success' => true]);
    }
}