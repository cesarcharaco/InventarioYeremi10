@extends('layouts.app')

@section('title', 'Portada de la Tienda')

@section('content')
<main class="app-content">
    <div class="app-title">
        <div>
            <h1><i class="fa fa-images"></i> Portada de la Tienda</h1>
            <p>Carrusel principal de la landing (máximo 10 diapositivas)</p>
        </div>
    </div>

    <div class="row">
        <div class="col-md-5">
            <div class="tile">
                <h3 class="tile-title">Buscar insumo con fotos</h3>
                <input type="text" id="buscar" class="form-control" placeholder="Producto o serial...">
                <div id="resultados" class="mt-3" style="max-height:260px; overflow-y:auto;"></div>
                <div id="detalle" class="mt-3"></div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="tile">
                <h3 class="tile-title">
                    Diapositivas seleccionadas
                    (<span id="contador">0</span>/10)
                </h3>

                <div id="carrito" class="mb-3">
                    <p class="text-muted" id="carrito-vacio">Aún no has agregado diapositivas.</p>
                </div>

                <button id="guardar" class="btn btn-primary btn-block" disabled>
                    <i class="fa fa-save mr-1"></i> Guardar carrusel
                </button>

                <hr>

                <h5 class="mb-3">Diapositivas guardadas</h5>
                <div id="guardadas">
                    @forelse($slides as $slide)
                        <div class="d-flex align-items-center border rounded p-2 mb-2" data-id="{{ $slide->id }}">
                            <img src="{{ $slide->imagen }}" style="width:70px;height:48px;object-fit:cover;border-radius:6px;margin-right:12px;">
                            <div class="flex-grow-1">
                                <strong style="font-size:0.9rem;">{{ $slide->titulo ?: $slide->insumo->producto }}</strong>
                                @if($slide->insumo->descripcion)
                                    <div class="text-muted" style="font-size:0.78rem;">{{ Str::limit($slide->insumo->descripcion, 90) }}</div>
                                @endif
                                <div class="text-muted" style="font-size:0.75rem;">{{ $slide->insumo->serial }}</div>
                            </div>
                            <button class="btn btn-sm {{ $slide->activo ? 'btn-success' : 'btn-secondary' }} mr-1 btn-toggle" title="Activar / desactivar">
                                <i class="fa fa-power-off"></i>
                            </button>
                            <button class="btn btn-sm btn-danger btn-eliminar" title="Eliminar">
                                <i class="fa fa-trash"></i>
                            </button>
                        </div>
                    @empty
                        <p class="text-muted">Todavía no hay diapositivas guardadas.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</main>
@endsection

@section('scripts')
<script>
    const CSRF = '{{ csrf_token() }}';
    const RUTAS = {
        buscar: "{{ route('landing.carrusel.buscar') }}",
        insumo: "{{ url('admin/landing/carrusel/insumo') }}",
        guardar: "{{ route('landing.carrusel.store') }}",
        base: "{{ url('admin/landing/carrusel') }}"
    };

    let carrito = [];
    let insumoActual = null;
    let fotoSeleccionada = null;

    const $resultados = $('#resultados');
    const $detalle = $('#detalle');
    const $carrito = $('#carrito');
    const $guardar = $('#guardar');

    let timer;
    $('#buscar').on('input', function () {
        clearTimeout(timer);
        const q = $(this).val();
        timer = setTimeout(() => buscarInsumos(q), 300);
    });

    function buscarInsumos(q) {
        if (q.length < 2) { $resultados.html(''); return; }
        $.get(RUTAS.buscar, { q }, function (data) {
            if (!data.length) {
                $resultados.html('<p class="text-muted mb-0">Sin resultados con fotos.</p>');
                return;
            }
            let html = '';
            data.forEach(i => {
                const desc = i.descripcion ? (i.descripcion.length > 90 ? i.descripcion.substring(0, 90) + '…' : i.descripcion) : '';
                html += `<div class="border rounded p-2 mb-1 item-buscar" style="cursor:pointer" data-id="${i.id}">
                            <strong style="font-size:0.88rem;">${i.producto}</strong>
                            ${desc ? `<div class="text-muted" style="font-size:0.78rem;">${desc}</div>` : ''}
                            <div class="text-muted" style="font-size:0.75rem;">${i.serial} · $${i.precio_venta_usd}</div>
                         </div>`;
            });
            $resultados.html(html);
        });
    }

    $(document).on('click', '.item-buscar', function () {
        const id = $(this).data('id');
        $.get(`${RUTAS.insumo}/${id}`, function (data) {
            insumoActual = data;
            fotoSeleccionada = data.fotos.find(f => f.es_principal)?.id || data.fotos[0]?.id || null;
            renderDetalle(data);
        });
    });

    function renderDetalle(data) {
        let fotos = '';
        data.fotos.forEach(f => {
            const sel = f.id === fotoSeleccionada ? 'border:3px solid #C81E2B;' : 'border:1px solid #ddd;';
            fotos += `<img src="${f.thumb}" class="foto-opcion" data-id="${f.id}"
                        style="width:70px;height:70px;object-fit:cover;border-radius:6px;cursor:pointer;${sel}">`;
        });

        $detalle.html(`
            <div class="border-top pt-3">
                <h6 class="mb-1">${data.producto}</h6>
                <p class="text-muted mb-2" style="font-size:0.82rem;">${data.serial} · ${data.categoria ?? 'General'} · $${data.precio}</p>
                ${data.descripcion ? `<p style="font-size:0.82rem; color:#495057; background:#f8f9fa; padding:8px 10px; border-radius:6px;">${data.descripcion}</p>` : ''}
                <label class="small font-weight-bold">Elige la foto</label>
                <div class="d-flex gap-2 flex-wrap mb-3" style="gap:8px;">${fotos}</div>
                <input type="text" id="titulo" class="form-control mb-2" placeholder="Título (opcional)" maxlength="150">
                <input type="text" id="subtitulo" class="form-control mb-2" placeholder="Subtítulo (opcional)" maxlength="200">
                <button id="agregar" class="btn btn-success btn-block">
                    <i class="fa fa-plus mr-1"></i> Agregar al carrusel
                </button>
            </div>
        `);
    }

    $(document).on('click', '.foto-opcion', function () {
        fotoSeleccionada = $(this).data('id');
        $('.foto-opcion').css('border', '1px solid #ddd');
        $(this).css('border', '3px solid #C81E2B');
    });

    $(document).on('click', '#agregar', function () {
        if (carrito.length >= 10) {
            Swal.fire('Límite alcanzado', 'El carrusel admite hasta 10 diapositivas.', 'warning');
            return;
        }
        if (carrito.some(c => c.insumo_id === insumoActual.id)) {
            Swal.fire('Ya agregado', 'Este insumo ya está en el carrito.', 'info');
            return;
        }
        carrito.push({
            insumo_id: insumoActual.id,
            foto_id: fotoSeleccionada,
            titulo: $('#titulo').val(),
            subtitulo: $('#subtitulo').val(),
            nombre: insumoActual.producto,
            descripcion: insumoActual.descripcion || '',
            thumb: insumoActual.fotos.find(f => f.id === fotoSeleccionada)?.thumb || insumoActual.fotos[0].thumb
        });
        $detalle.html('');
        $resultados.html('');
        $('#buscar').val('');
        renderCarrito();
    });

    function renderCarrito() {
        $('#contador').text(carrito.length);
        $guardar.prop('disabled', carrito.length === 0);

        if (!carrito.length) {
            $carrito.html('<p class="text-muted" id="carrito-vacio">Aún no has agregado diapositivas.</p>');
            return;
        }

        let html = '';
        carrito.forEach((c, i) => {
            html += `<div class="d-flex align-items-center border rounded p-2 mb-2">
                        <img src="${c.thumb}" style="width:70px;height:48px;object-fit:cover;border-radius:6px;margin-right:12px;">
                        <div class="flex-grow-1">
                            <strong style="font-size:0.9rem;">${c.titulo || c.nombre}</strong>
                            ${c.descripcion ? `<div class="text-muted" style="font-size:0.78rem;">${c.descripcion.substring(0, 90)}${c.descripcion.length > 90 ? '…' : ''}</div>` : ''}
                        </div>
                        <button class="btn btn-sm btn-danger btn-quitar" data-index="${i}">
                            <i class="fa fa-times"></i>
                        </button>
                     </div>`;
        });
        $carrito.html(html);
    }

    $(document).on('click', '.btn-quitar', function () {
        carrito.splice($(this).data('index'), 1);
        renderCarrito();
    });

    $guardar.on('click', function () {
        $.ajax({
            url: RUTAS.guardar,
            type: 'POST',
            data: { _token: CSRF, items: carrito },
            success: function () {
                Swal.fire('Guardado', 'El carrusel se actualizó correctamente.', 'success')
                    .then(() => location.reload());
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'No se pudo guardar.', 'error');
            }
        });
    });

    $(document).on('click', '.btn-eliminar', function () {
        const cont = $(this).closest('[data-id]');
        const id = cont.data('id');
        Swal.fire({
            title: '¿Eliminar diapositiva?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar'
        }).then(r => {
            if (r.isConfirmed) {
                $.ajax({
                    url: `${RUTAS.base}/${id}`,
                    type: 'POST',
                    data: { _token: CSRF, _method: 'DELETE' },
                    success: () => cont.remove()
                });
            }
        });
    });

    $(document).on('click', '.btn-toggle', function () {
        const cont = $(this).closest('[data-id]');
        const id = cont.data('id');
        const btn = $(this);
        $.ajax({
            url: `${RUTAS.base}/${id}/toggle`,
            type: 'POST',
            data: { _token: CSRF, _method: 'PATCH' },
            success: function (res) {
                btn.toggleClass('btn-success', res.activo).toggleClass('btn-secondary', !res.activo);
            }
        });
    });
</script>
@endsection