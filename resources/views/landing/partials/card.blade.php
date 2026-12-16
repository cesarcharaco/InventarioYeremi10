@php
    $foto     = $producto->fotos->first();
    $agotado  = ($producto->stock_disponible ?? 0) <= 0;
    $promos   = $producto->promos ?? collect();
    $enOferta = $promos->isNotEmpty();

    $precioLista   = $producto->precio_lista_usd ?? $producto->precio_venta_usd;
    $precioListaBs = $producto->precio_lista_bs ?? $producto->precio_venta_bs;

    if ($enOferta) {
        $mismoPct = $promos->pluck('pct')->unique()->count() === 1;
        $textoLocales = $promos->map(fn ($x) => $mismoPct ? $x['local'] : $x['local'] . ' (-' . (float) $x['pct'] . '%)')->implode(', ');
        $hasta = optional($promos->first()['hasta'])->format('d/m/Y');
    }
@endphp
<a href="{{ route('landing.producto', $producto->id) }}" class="card">
    <div class="card-media">
        @if($foto)
            <img src="{{ $foto->thumb }}" alt="{{ $producto->producto }}" loading="lazy">
        @else
            <div class="placeholder-img">
                <i class="fas fa-image"></i>
                <span>Fotografía en preparación</span>
            </div>
        @endif

        @if($agotado)
            <span class="badge-out">AGOTADO</span>
        @elseif($enOferta)
            <span class="badge-off">-{{ (float) $producto->promo_pct }}%</span>
        @endif
    </div>
    <div class="card-body">
        <span class="card-cat">{{ optional($producto->categoria)->categoria ?? 'General' }}</span>
        <h3 class="card-title">{{ $producto->producto }}</h3>
        <span class="card-sku">SKU: {{ $producto->serial }}</span>

        @if($enOferta)
            <span class="card-locales" title="{{ $textoLocales }}">
                <i class="fas fa-store"></i> {{ $textoLocales }}
            </span>
        @endif

        <div class="card-price">
            @if($enOferta)
                <span class="price-old">${{ number_format($precioLista, 2) }}</span>
                <span class="usd price-new">{{ !$mismoPct ? 'Desde ' : '' }}${{ number_format($producto->precio_oferta_usd, 2) }}</span>
                @if($producto->precio_oferta_bs)
                    <span class="bs">Bs. {{ number_format($producto->precio_oferta_bs, 2) }}</span>
                @endif
                @if($hasta)
                    <span class="promo-hasta">Válida hasta {{ $hasta }}</span>
                @endif
            @else
                <span class="usd">${{ number_format($precioLista, 2) }}</span>
                @if($precioListaBs)
                    <span class="bs">Bs. {{ number_format($precioListaBs, 2) }}</span>
                @endif
            @endif
        </div>
    </div>
</a>