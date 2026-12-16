@extends('layouts.landing')

@section('title', 'YERMOTORS RESPUESTOS C.A. - Repuestos Automotrices')

@section('content')
@include('landing.partials.carrusel', ['slides' => $slides])

@if($slides->isEmpty())
    <section class="hero">
        <div class="container">
            <h1>Repuestos que <span>mantienen tu motor</span> en marcha</h1>
            <p>Encuentra piezas y accesorios originales para tu vehículo.</p>
            <form action="{{ route('landing.catalogo') }}" method="GET" class="search-bar">
                <input type="text" name="q" placeholder="Busca por producto, marca o serial...">
                <button type="submit"><i class="fas fa-search"></i></button>
            </form>
        </div>
    </section>
@endif

<section class="section">
    <div class="container">
        <h2 class="section-title">Productos <span>destacados</span></h2>
        <p class="section-sub">Una selección de nuestros repuestos más recientes.</p>

        @if($destacados->count())
            <div class="grid">
                @foreach($destacados as $producto)
                    @include('landing.partials.card', ['producto' => $producto])
                @endforeach
            </div>
            <div style="text-align:center; margin-top:40px;">
                <a href="{{ route('landing.catalogo') }}" class="btn btn-outline">Ver catálogo completo</a>
            </div>
        @else
            <p style="color:var(--muted);">Aún no hay productos publicados. Vuelve pronto.</p>
        @endif
    </div>
</section>

@if($promociones->count())
<section class="section promo-section">
    <div class="container">
        <h2 class="section-title"><span>Promociones</span> vigentes</h2>
        <p class="section-sub">Descuentos activos por tiempo limitado. Cada oferta indica el local donde aplica.</p>

        <div class="grid">
            @foreach($promociones as $producto)
                @include('landing.partials.card', ['producto' => $producto])
            @endforeach
        </div>

        <div style="text-align:center; margin-top:40px;">
            <a href="{{ route('landing.catalogo') }}" class="btn btn-primary">Ver todo el catálogo</a>
        </div>
    </div>
</section>
@endif

@if($categorias->count())
<section class="section" style="padding-top:0;">
    <div class="container">
        <h2 class="section-title">Explora por <span>categoría</span></h2>
        <p class="section-sub">Encuentra rápido lo que buscas.</p>
        <div style="display:flex; flex-wrap:wrap; gap:12px;">
            @foreach($categorias as $cat)
                <a href="{{ route('landing.catalogo', ['categoria' => $cat->id]) }}"
                   style="background:var(--surface); border:1px solid var(--border); border-left:3px solid var(--amber); padding:12px 22px; border-radius:8px; font-weight:600; color:var(--text);">
                    {{ $cat->categoria }}
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif
@endsection