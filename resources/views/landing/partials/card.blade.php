@php
    $foto = $producto->fotos->first();
    $agotado = ($producto->stock_disponible ?? 0) <= 0;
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
        @endif
    </div>
    <div class="card-body">
        <span class="card-cat">{{ optional($producto->categoria)->categoria ?? 'General' }}</span>
        <h3 class="card-title">{{ $producto->producto }}</h3>
        <span class="card-sku">SKU: {{ $producto->serial }}</span>
        <div class="card-price">
            <span class="usd">${{ number_format($producto->precio_venta_usd, 2) }}</span>
            @if($producto->precio_venta_bs)
                <span class="bs">Bs. {{ number_format($producto->precio_venta_bs, 2) }}</span>
            @endif
        </div>
    </div>
</a>