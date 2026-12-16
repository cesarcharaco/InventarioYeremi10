@extends('layouts.landing')

@section('title', $insumo->producto . ' - YERMOTORS')
@section('meta_description', Str::limit($insumo->descripcion, 150))

@section('content')
@php
    $promos   = $insumo->promos ?? collect();
    $enOferta = $promos->isNotEmpty();

    $precioLista   = $insumo->precio_lista_usd ?? $insumo->precio_venta_usd;
    $precioListaBs = $insumo->precio_lista_bs ?? $insumo->precio_venta_bs;

    if ($enOferta) {
        $mismoPct     = $promos->pluck('pct')->unique()->count() === 1;
        $textoLocales = $promos->map(fn ($x) => $mismoPct ? $x['local'] : $x['local'] . ' (-' . (float) $x['pct'] . '%)')->implode(', ');
        $hasta        = optional($promos->first()['hasta'])->format('d/m/Y');
    }
@endphp
<section class="section" style="padding-top:50px;">
    <div class="container">
        <a href="{{ url()->previous() }}" style="color:var(--muted); font-size:0.9rem;">
            <i class="fas fa-arrow-left"></i> Volver
        </a>

        <div style="display:grid; grid-template-columns:1.2fr 1fr; gap:40px; margin-top:25px;">
            {{-- Galería --}}
            <div>
                @php $principal = $insumo->fotos->first(); @endphp
                <div style="background:var(--surface); border:1px solid var(--border); border-radius:14px; height:420px; display:flex; align-items:center; justify-content:center; overflow:hidden;">
                    @if($principal)
                        <img id="galeriaPrincipal" src="{{ $principal->large }}" alt="{{ $insumo->producto }}"
                             style="width:100%; height:100%; object-fit:contain;">
                    @else
                        <div class="placeholder-img">
                            <i class="fas fa-image"></i>
                            <span>Fotografía en preparación</span>
                        </div>
                    @endif
                </div>

                @if($insumo->fotos->count() > 1)
                    <div style="display:flex; gap:10px; margin-top:12px; flex-wrap:wrap;">
                        @foreach($insumo->fotos as $foto)
                            <img src="{{ $foto->thumb }}" alt=""
                                 onclick="document.getElementById('galeriaPrincipal').src='{{ $foto->large }}'"
                                 style="width:80px; height:80px; object-fit:cover; border-radius:8px; border:1px solid var(--border); cursor:pointer;">
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Info --}}
            <div>
                <span style="display:inline-block; font-size:0.72rem; text-transform:uppercase; letter-spacing:1px; background:var(--amber-soft); color:var(--amber-text); padding:4px 10px; border-radius:4px; font-weight:700;">
                    {{ optional($insumo->categoria)->categoria ?? 'General' }}
                </span>
                <h1 style="font-size:1.9rem; font-weight:800; margin:10px 0 8px; color:var(--text);">{{ $insumo->producto }}</h1>
                <p style="color:var(--muted); font-size:0.9rem;">SKU: {{ $insumo->serial }}</p>

                <div style="margin:22px 0; padding:20px; background:var(--surface); border:1px solid var(--border); border-radius:12px;">
                    @if($enOferta)
                        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                            <span style="background:var(--red); color:#fff; font-size:0.72rem; font-weight:800; letter-spacing:1px; padding:4px 10px; border-radius:4px;">
                                <i class="fas fa-tags"></i> PROMOCIÓN
                            </span>
                            <span style="background:var(--red); color:#fff; font-size:0.85rem; font-weight:800; padding:4px 10px; border-radius:999px;">
                                -{{ (float) $insumo->promo_pct }}%
                            </span>
                        </div>

                        <span style="display:block; color:var(--muted); text-decoration:line-through; font-size:1.05rem;">
                            ${{ number_format($precioLista, 2) }}
                        </span>
                        <span style="display:block; font-size:2rem; font-weight:800; color:var(--red);">
                            {{ !$mismoPct ? 'Desde ' : '' }}${{ number_format($insumo->precio_oferta_usd, 2) }}
                        </span>
                        @if($insumo->precio_oferta_bs)
                            <span style="color:var(--muted); font-size:0.95rem;">Bs. {{ number_format($insumo->precio_oferta_bs, 2) }}</span>
                        @endif

                        <div style="margin-top:14px; font-size:0.85rem; color:var(--muted); font-weight:600;">
                            <i class="fas fa-store" style="color:var(--amber-text);"></i> Aplica en: {{ $textoLocales }}
                        </div>
                        @if($hasta)
                            <div style="margin-top:4px; font-size:0.8rem; color:var(--muted);">Válida hasta {{ $hasta }}</div>
                        @endif
                    @else
                        <span style="display:block; font-size:2rem; font-weight:800; color:var(--text);">${{ number_format($precioLista, 2) }}</span>
                        @if($precioListaBs)
                            <span style="color:var(--muted); font-size:0.95rem;">Bs. {{ number_format($precioListaBs, 2) }}</span>
                        @endif
                    @endif
                </div>

                <div style="margin-bottom:20px;">
                    @if($stock > 0)
                        <span style="color:#15803d; font-weight:700; font-size:0.9rem;">
                            <i class="fas fa-check-circle"></i> Disponible ({{ $stock }} en inventario)
                        </span>
                    @else
                        <span style="color:var(--muted); font-weight:700; font-size:0.9rem;">
                            <i class="fas fa-times-circle"></i> Agotado temporalmente
                        </span>
                    @endif
                </div>

                @if($insumo->descripcion)
                    <p style="color:var(--muted); margin-bottom:25px;">{{ $insumo->descripcion }}</p>
                @endif

                <a href="https://wa.me/584140863107?text={{ urlencode('Hola, me interesa el producto: ' . $insumo->producto .' : '.$insumo->descripcion. ' (SKU ' . $insumo->serial . ')') }}"
                   target="_blank" class="btn btn-primary btn-block" style="margin-bottom:10px;">
                    <i class="fab fa-whatsapp"></i> Cotizar por WhatsApp
                </a>
                <a href="{{ route('landing.catalogo') }}" class="btn btn-outline btn-block">Seguir explorando</a>
            </div>
        </div>

        @if($relacionados->count())
            <div style="margin-top:60px;">
                <h2 class="section-title">Productos <span>relacionados</span></h2>
                <div class="grid" style="margin-top:25px;">
                    @foreach($relacionados as $producto)
                        @include('landing.partials.card', ['producto' => $producto])
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>

<style>
    @media (max-width: 768px) {
        section .container > div[style*="grid-template-columns"] { grid-template-columns: 1fr !important; gap: 25px !important; }
    }
</style>
@endsection