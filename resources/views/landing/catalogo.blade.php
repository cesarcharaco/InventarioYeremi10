@extends('layouts.landing')

@section('title', 'Catálogo - YERMOTORS RESPUESTOS C.A.')

@section('content')
<section class="section" style="padding-top:50px;">
    <div class="container">
        <h1 class="section-title">Catálogo de <span>repuestos</span></h1>
        <p class="section-sub">{{ $productos->total() }} productos disponibles.</p>

        <form method="GET" action="{{ route('landing.catalogo') }}"
              style="background:var(--surface); border:1px solid var(--border); border-radius:12px; padding:20px; margin-bottom:35px; display:grid; grid-template-columns:2fr 1fr 1fr 1fr auto; gap:12px;">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Buscar producto..."
                   style="background:var(--surface-soft); border:1px solid var(--border); border-radius:8px; padding:12px; color:var(--text); font-size:15px;">
            <select name="categoria" style="background:var(--surface-soft); border:1px solid var(--border); border-radius:8px; padding:12px; color:var(--text);">
                <option value="">Todas las categorías</option>
                @foreach($categorias as $cat)
                    <option value="{{ $cat->id }}" {{ request('categoria') == $cat->id ? 'selected' : '' }}>{{ $cat->categoria }}</option>
                @endforeach
            </select>
            <select name="disponible" style="background:var(--surface-soft); border:1px solid var(--border); border-radius:8px; padding:12px; color:var(--text);">
                <option value="">Disponibilidad</option>
                <option value="1" {{ request('disponible') === '1' ? 'selected' : '' }}>Solo disponibles</option>
            </select>
            <select name="orden" style="background:var(--surface-soft); border:1px solid var(--border); border-radius:8px; padding:12px; color:var(--text);">
                <option value="recientes" {{ request('orden') === 'recientes' ? 'selected' : '' }}>Más recientes</option>
                <option value="precio_asc" {{ request('orden') === 'precio_asc' ? 'selected' : '' }}>Menor precio</option>
                <option value="precio_desc" {{ request('orden') === 'precio_desc' ? 'selected' : '' }}>Mayor precio</option>
            </select>
            <button type="submit" class="btn btn-primary">Filtrar</button>
        </form>

        @if($productos->count())
            <div class="grid">
                @foreach($productos as $producto)
                    @include('landing.partials.card', ['producto' => $producto])
                @endforeach
            </div>

            <div class="catalogo-pagination">
                {{ $productos->links() }}
            </div>
        @else
            <div style="text-align:center; padding:70px 20px; color:var(--muted);">
                <i class="fas fa-box-open" style="font-size:3rem; margin-bottom:15px; display:block; color:#94A3B8;"></i>
                <p>No encontramos productos con esos filtros.</p>
                <a href="{{ route('landing.catalogo') }}" class="btn btn-outline" style="margin-top:20px;">Limpiar filtros</a>
            </div>
        @endif
    </div>
</section>

<style>
    .catalogo-pagination {
        margin-top: 40px;
        display: flex;
        justify-content: center;
    }

    .catalogo-pagination nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: center;
        gap: 10px;
        width: 100%;
    }

    .catalogo-pagination nav > div:first-child {
        display: none;
    }

    .catalogo-pagination nav > div:last-child {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 12px;
        width: 100%;
    }

    .catalogo-pagination p {
        color: var(--muted);
        font-size: 0.875rem;
        margin: 0;
        text-align: center;
    }

    .catalogo-pagination span[aria-current="page"] > span,
    .catalogo-pagination a,
    .catalogo-pagination span[aria-disabled="true"] > span {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 38px;
        height: 38px;
        padding: 0 12px;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text);
    }

    .catalogo-pagination a:hover {
        border-color: var(--red);
        color: var(--red);
    }

    .catalogo-pagination span[aria-current="page"] > span {
        background: var(--red);
        border-color: var(--red);
        color: #ffffff;
    }

    .catalogo-pagination span[aria-disabled="true"] > span {
        opacity: 0.45;
        cursor: not-allowed;
    }

    .catalogo-pagination svg {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
    }

    @media (max-width: 768px) {
        form[method="GET"] { grid-template-columns: 1fr !important; }
        .catalogo-pagination span[aria-current="page"] > span,
        .catalogo-pagination a,
        .catalogo-pagination span[aria-disabled="true"] > span {
            min-width: 34px;
            height: 34px;
            padding: 0 8px;
            font-size: 0.8rem;
        }
    }
</style>
@endsection