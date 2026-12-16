@extends('layouts.app')

@section('title') Precios de Insumos @endsection

@section('content')
<main class="app-content">
  @cannot('ver-costos')
    <div class="row">
        <div class="col-md-12">
            <div class="tile text-center">
                <h1 class="text-danger"><i class="fa fa-exclamation-triangle"></i> Acceso Restringido</h1>
                <p>No tienes permisos suficientes para gestionar los costos de la empresa.</p>
                <a href="{{ route('home') }}" class="btn btn-primary">Volver al Inicio</a>
            </div>
        </div>
    </div>
  @else
  <div class="app-title">
    <div>
      <h1><i class="fa fa-th-list"></i> SAYER</h1>
      <p>Sistema Administrativo | Yermotos Repuestos C.A.</p>
    </div>
    <ul class="app-breadcrumb breadcrumb">
      <li class="breadcrumb-item"><a href="{{ route('home') }}"><i class="fa fa-home fa-lg"></i></a></li>
      <li class="breadcrumb-item">SAYER</li>
      <li class="breadcrumb-item"><a href="{{ route('insumos.index') }}">Insumos</a></li>
      <li class="breadcrumb-item">Lista de Precios</li>
    </ul>
  </div>

  <div class="tile mb-4">
    <div class="tile-body">
      <div class="table-responsive">
        <table class="table table-hover table-bordered" id="tabla-precios">
          <thead>
            <tr class="bg-dark text-white">
              <th>Producto / Serial</th>
              <th class="text-center" width="150">Costo ($)</th>
              <th class="text-center" style="background-color: #27ae60; color: white;">Venta BCV ($)</th>
              <th class="text-center" style="background-color: #6c5ce7; color: white;">Ajuste</th>
              <th class="text-center" style="background-color: #00b894; color: white;">Precio Lista ($)</th>
              <th class="text-center" style="background-color: #2980b9; color: white;">Venta BS</th>
              <th class="text-center" style="background-color: #e67e22; color: white;">Venta USDT</th>
              <th>Modelo de Venta</th>
            </tr>
          </thead>
          <tbody>
            @foreach($insumos as $key)
            <tr data-id="{{ $key->id }}"
                data-base="{{ $key->precio_venta_usd }}"
                data-ajuste-tipo="{{ $key->ajuste_tipo }}"
                data-ajuste-valor="{{ $key->ajuste_valor }}"
                data-tasa-bcv="{{ $key->tasa_bcv }}"
                data-tasa-binance="{{ $key->tasa_binance }}"
                data-factor-bcv="{{ $key->factor_bcv }}"
                data-factor-usdt="{{ $key->factor_usdt }}"
                data-porcentaje-extra="{{ $key->porcentaje_extra }}">

                <td>
                    <small class="text-primary font-italic">{{ $key->serial }}:</small>
                    <span class="font-weight-bold text-dark">{{ $key->producto }}</span>
                    <small class="text-muted mt-1" style="line-height: 1.2;">
                        <i class="fa fa-info-circle fa-xs mr-1"></i> {{ $key->descripcion }}
                    </small>
                </td>

                @can('editar-costos')
                    <td class="text-center celda-editable" style="cursor: pointer; position: relative;">
                        <span class="costo-texto font-weight-bold text-secondary">${{ number_format($key->costo, 2) }}</span>
                        <div class="contenedor-edicion d-none">
                          <input type="number" step="0.01" class="form-control input-costo form-control-sm" value="{{ $key->costo }}">
                          <div class="mt-1">
                            <button class="btn btn-success btn-sm btn-guardar"><i class="fa fa-check"></i></button>
                            <button class="btn btn-danger btn-sm btn-cancelar"><i class="fa fa-times"></i></button>
                          </div>
                        </div>
                    </td>
                @else
                    <td class="text-center celda-no-editable" style="position: relative;">
                        <span class="costo-texto2 font-weight-bold text-secondary">{{ $key->costo }}</span>
                    </td>
                @endcan

                <td class="text-center font-weight-bold col-venta-usd" style="color: #1e8449; background-color: #eafaf1;">
                    ${{ number_format($key->precio_venta_usd, 2) }}
                </td>

                <td class="text-center ajuste-cell">
                    @php
                        $precioBase = (float) ($key->precio_venta_usd ?? 0);
                        $valorAjuste = (float) ($key->ajuste_valor ?? 0);
                        $tipoAjuste = $key->ajuste_tipo;

                        if ($key->ajuste_id) {
                            if ($tipoAjuste === 'porcentaje') {
                                $precioFinal = $precioBase * (1 + ($valorAjuste / 100));
                            } elseif ($tipoAjuste === 'monto') {
                                $precioFinal = $precioBase + $valorAjuste;
                            } else {
                                $precioFinal = $valorAjuste;
                            }
                        }
                    @endphp

                    @can('editar-datos-maestros')
                        <button type="button" class="btn btn-sm btn-outline-primary btn-ajuste" title="Editar ajuste de precio">
                            <i class="fa fa-usd"></i> Ajustar
                        </button>
                    @endcan

                    @if($key->ajuste_id)
                        <div class="mt-1 d-flex flex-column align-items-center" style="gap: 3px;">
                            <span class="badge badge-success badge-ajuste">
                                @if($tipoAjuste === 'porcentaje')
                                    +{{ rtrim(rtrim(number_format($valorAjuste, 2, '.', ''), '0'), '.') }}%
                                @elseif($tipoAjuste === 'monto')
                                    +${{ number_format($valorAjuste, 2) }}
                                @else
                                    Fijo
                                @endif
                            </span>

                            <span class="font-weight-bold text-dark" style="font-size: 0.9rem; line-height: 1.2;">
                                ${{ number_format($precioFinal, 2) }}
                            </span>

                            @if($tipoAjuste === 'porcentaje' || $tipoAjuste === 'monto')
                                <small class="text-muted" style="font-size: 0.72rem; line-height: 1.1;">
                                <!--    Base: ${{ number_format($precioBase, 2) }} -->
                                </small>
                            @endif
                        </div>
                    @else
                        <div class="mt-1">
                            <span class="badge badge-secondary badge-ajuste">Sin ajuste</span>
                        </div>
                    @endif
                </td>

                <td class="text-center font-weight-bold col-lista" style="color: {{ $key->precio_lista_usd > $key->precio_venta_usd ? '#0b7285' : '#6c757d' }};">
                    ${{ number_format($key->precio_lista_usd, 2) }}
                </td>

                <td class="text-center font-weight-bold col-venta-bs" style="color: #21618c; background-color: #ebf5fb;">
                    {{ number_format($key->precio_venta_bs, 2) }} <small>Bs</small>
                </td>

                <td class="text-center font-weight-bold col-venta-usdt" style="color: #a04000; background-color: #fef5e7;">
                    {{ number_format($key->precio_venta_usdt, 2) }} <small>USDT</small>
                </td>

                <td>
                    <span class="badge badge-primary">{{ $key->nombre_modelo }}</span>
                </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- MODAL DE AJUSTE DE PRECIO --}}
  <div class="modal fade" id="modalAjustePrecio" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content">
        <div class="modal-header bg-dark text-white">
          <h5 class="modal-title"><i class="fa fa-sliders"></i> Ajuste de Precio</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form id="formAjustePrecio">
          @csrf
          <input type="hidden" id="ajuste_insumo_id">
          <div class="modal-body">
            <p class="mb-1 font-weight-bold" id="ajuste_producto"></p>
            <small class="text-muted d-block mb-3">
              Precio base del modelo: <strong id="ajuste_base"></strong>
            </small>

            <div id="ajuste_error" class="alert alert-danger d-none"></div>

            <div class="form-group">
              <label class="font-weight-bold">Tipo de ajuste</label>
              <select id="ajuste_tipo" class="form-control" required>
                <option value="porcentaje">Porcentaje (%)</option>
                <option value="monto">Monto fijo en dólares ($)</option>
                <option value="precio_final">Precio final en dólares ($)</option>
              </select>
            </div>

            <div class="form-group">
              <label class="font-weight-bold" id="ajuste_valor_label">Valor</label>
              <input type="number" step="0.01" min="0" id="ajuste_valor" class="form-control" required>
              <small class="form-text text-muted" id="ajuste_valor_hint"></small>
            </div>

            <div class="form-group mb-0">
              <label class="font-weight-bold">Motivo (opcional)</label>
              <input type="text" id="ajuste_motivo" class="form-control" maxlength="255"
                     placeholder="Ej: incremento por costo de importación">
            </div>

            <div class="alert alert-info mt-3 mb-0">
              Precio de lista resultante: <strong id="ajuste_preview">$0.00</strong>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-danger mr-auto d-none" id="btnQuitarAjuste">
              <i class="fa fa-trash"></i> Quitar ajuste
            </button>
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-primary" id="btnGuardarAjuste">
              <i class="fa fa-save"></i> Guardar ajuste
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
  @endcannot
</main>
@endsection

@section('scripts')
<script>
$(document).ready(function() {
    var lenguajeEspanol = {
        "decimal": "",
        "emptyTable": "No hay información",
        "info": "Mostrando _START_ a _END_ de _TOTAL_ entradas",
        "infoEmpty": "Mostrando 0 a 0 de 0 entradas",
        "infoFiltered": "(Filtrado de _MAX_ entradas totales)",
        "infoPostFix": "",
        "thousands": ",",
        "lengthMenu": "Mostrar _MENU_ entradas",
        "loadingRecords": "Cargando...",
        "processing": "Procesando...",
        "search": "Buscar:",
        "zeroRecords": "Sin resultados encontrados",
        "paginate": {
            "first": "Primero",
            "last": "Último",
            "next": "Siguiente",
            "previous": "Anterior"
        }
    };

    var tabla;
    try {
        tabla = $('#tabla-precios').DataTable({
            "responsive": true,
            "autoWidth": false,
            "language": lenguajeEspanol,
            "retrieve": true,
            "paging": true,
            "searching": true
        });
    } catch (e) {
        console.log("Error en DataTable: ", e);
    }

    // ---------- Precio de lista (igual que PrecioService::lista) ----------
    function listaConAjuste(base, tipo, valor) {
        var v = parseFloat(valor) || 0;
        var r = base;
        if (tipo === 'porcentaje')        r = base * (1 + v / 100);
        else if (tipo === 'monto')        r = base + v;
        else if (tipo === 'precio_final') r = v;
        r = Math.max(base, Math.round(r * 100) / 100);
        return r;
    }

    function textoBadgeAjuste(tipo, valor) {
        if (!tipo) return 'Sin ajuste';
        var v = parseFloat(valor) || 0;
        if (tipo === 'porcentaje') return '+' + v + '%';
        if (tipo === 'monto')      return '+$' + v.toFixed(2);
        return '= $' + v.toFixed(2);
    }

    // ---------- 1. Editar costo ----------
    $('#tabla-precios').on('click', '.celda-editable', function(e) {
        if ($(e.target).is('input, button, i')) return;

        $('.contenedor-edicion').addClass('d-none');
        $('.costo-texto').removeClass('d-none');

        $(this).find('.costo-texto').addClass('d-none');
        $(this).find('.contenedor-edicion').removeClass('d-none');
        $(this).find('.input-costo').focus().select();
    });

    // ---------- 2. Cálculo en tiempo real ----------
    $('#tabla-precios').on('input', '.input-costo', function() {
        let input = $(this);
        let fila = input.closest('tr');
        let nuevoCosto = parseFloat(input.val());

        if (isNaN(nuevoCosto) || nuevoCosto < 0) return;

        let tBcv     = parseFloat(fila.data('tasa-bcv'));
        let tBinance = parseFloat(fila.data('tasa-binance'));
        let fBcv     = parseFloat(fila.data('factor-bcv'));
        let fUsdt    = parseFloat(fila.data('factor-usdt'));
        let extra    = parseFloat(fila.data('porcentaje-extra')) || 0;

        let costoConMargen = nuevoCosto * (1 + extra);
        let vUsdBcv = (fBcv > 0) ? ((tBinance / tBcv) / fBcv) * costoConMargen : costoConMargen;
        let vUsdt   = (fUsdt > 0) ? costoConMargen / fUsdt : costoConMargen;
        let vBs     = vUsdBcv * tBcv;

        let lista = listaConAjuste(vUsdBcv, fila.data('ajuste-tipo'), fila.data('ajuste-valor'));

        fila.find('.col-venta-usd').text('$' + vUsdBcv.toFixed(2)).css('color', '#e67e22');
        fila.find('.col-venta-bs').html(vBs.toFixed(2) + ' <small>Bs</small>').css('color', '#e67e22');
        fila.find('.col-venta-usdt').html(vUsdt.toFixed(2) + ' <small>USDT</small>').css('color', '#e67e22');
        fila.find('.col-lista').text('$' + lista.toFixed(2)).css('color', '#e67e22');
    });

    // ---------- 3. Guardar costo ----------
    $('#tabla-precios').on('click', '.btn-guardar', function(e) {
        e.stopPropagation();
        let btn = $(this);
        let celda = btn.closest('.celda-editable');
        let fila = btn.closest('tr');
        let idInsumo = fila.data('id');
        let nuevoCosto = celda.find('.input-costo').val();

        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

        $.ajax({
            url: "{{ route('insumos.actualizarCosto') }}",
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                id: idInsumo,
                costo: nuevoCosto
            },
            success: function(response) {
                if (response.success) {
                    celda.find('.costo-texto').text('$' + parseFloat(nuevoCosto).toFixed(2)).removeClass('d-none');
                    celda.find('.contenedor-edicion').addClass('d-none');
                    btn.prop('disabled', false).html('<i class="fa fa-check"></i>');

                    fila.find('.col-venta-usd').css('color', '#1e8449');
                    fila.find('.col-venta-bs').css('color', '#21618c');
                    fila.find('.col-venta-usdt').css('color', '#a04000');
                    fila.find('.col-lista').css('color', '#6c757d');

                    tabla.row(fila).invalidate().draw(false);
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-check"></i>');
                alert('Error al guardar: ' + xhr.responseText);
            }
        });
    });

    $('#tabla-precios').on('keypress', '.input-costo', function(e) {
        if (e.which == 13) {
            $(this).closest('.celda-editable').find('.btn-guardar').click();
        }
    });

    $('#tabla-precios').on('click', '.btn-cancelar', function(e) {
        e.stopPropagation();
        location.reload();
    });

    // ---------- 4. Modal de ajuste ----------
    let ajusteBase = 0;
    let ajusteInsumoId = null;

    const HINTS = {
        porcentaje:   'Ej: 15 significa un 15% más sobre el precio base.',
        monto:        'Suma un monto fijo en dólares sobre el precio base.',
        precio_final: 'Fija el precio de venta final. No puede ser menor al base.'
    };

    function refrescarPreview() {
        let base = ajusteBase;
        let nueva = listaConAjuste(base, $('#ajuste_tipo').val(), $('#ajuste_valor').val());
        $('#ajuste_preview').text('$' + nueva.toFixed(2));
    }

    $('#ajuste_tipo').on('change', function() {
        $('#ajuste_valor_hint').text(HINTS[$(this).val()] || '');
        refrescarPreview();
    });
    $('#ajuste_valor').on('input', refrescarPreview);

    $('#tabla-precios').on('click', '.btn-ajuste', function(e) {
        e.stopPropagation();
        let fila = $(this).closest('tr');

        ajusteInsumoId = fila.data('id');
        ajusteBase     = parseFloat(fila.data('base')) || 0;

        let tipo  = fila.data('ajuste-tipo') || '';
        let valor = fila.data('ajuste-valor') || '';

        $('#ajuste_error').addClass('d-none').html('');
        $('#ajuste_insumo_id').val(ajusteInsumoId);
        $('#ajuste_producto').text(fila.find('td:first .font-weight-bold').first().text());
        $('#ajuste_base').text('$' + ajusteBase.toFixed(2));

        if (tipo) {
            $('#ajuste_tipo').val(tipo);
            $('#ajuste_valor').val(valor);
            $('#btnQuitarAjuste').removeClass('d-none');
        } else {
            $('#ajuste_tipo').val('porcentaje');
            $('#ajuste_valor').val('');
            $('#btnQuitarAjuste').addClass('d-none');
        }

        $('#ajuste_motivo').val('');
        $('#ajuste_valor_hint').text(HINTS[$('#ajuste_tipo').val()] || '');
        refrescarPreview();

        $('#modalAjustePrecio').modal('show');
    });

    function pintarFilaAjuste(fila, tipo, valor, lista) {
        fila.attr('data-ajuste-tipo', tipo || '');
        fila.attr('data-ajuste-valor', valor || '');

        let $badge = fila.find('.badge-ajuste');
        $badge.text(textoBadgeAjuste(tipo, valor))
              .removeClass('badge-success badge-secondary')
              .addClass(tipo ? 'badge-success' : 'badge-secondary');

        let base = parseFloat(fila.find('.col-venta-usd').text().replace(/[^0-9.\-]/g, '')) || 0;
        let listaVal = (lista !== undefined && lista !== null)
            ? parseFloat(lista)
            : listaConAjuste(base, tipo, valor);

        fila.find('.col-lista')
            .text('$' + listaVal.toFixed(2))
            .css('color', listaVal > base ? '#0b7285' : '#6c757d');
    }

    $('#formAjustePrecio').on('submit', function(e) {
        e.preventDefault();

        let btn = $('#btnGuardarAjuste');
        let tipo = $('#ajuste_tipo').val();
        let valor = $('#ajuste_valor').val();

        if (valor === '' || parseFloat(valor) < 0) {
            $('#ajuste_error').removeClass('d-none').html('Ingrese un valor válido.');
            return;
        }

        let url = "{{ route('insumos.ajuste.store', ['id' => '__ID__']) }}".replace('__ID__', ajusteInsumoId);

        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Guardando...');
        $('#ajuste_error').addClass('d-none').html('');

        $.ajax({
            url: url,
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                tipo: tipo,
                valor: valor,
                motivo: $('#ajuste_motivo').val()
            },
            success: function(res) {
                btn.prop('disabled', false).html('<i class="fa fa-save"></i> Guardar ajuste');

                if (res.success) {
                    let fila = $('#tabla-precios tr[data-id="' + ajusteInsumoId + '"]');
                    pintarFilaAjuste(fila, tipo, valor, res.precio_lista);
                    $('#modalAjustePrecio').modal('hide');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false).html('<i class="fa fa-save"></i> Guardar ajuste');
                let msg = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : 'No se pudo guardar el ajuste.';
                $('#ajuste_error').removeClass('d-none').html(msg);
            }
        });
    });

    $('#btnQuitarAjuste').on('click', function() {
        let url = "{{ route('insumos.ajuste.destroy', ['id' => '__ID__']) }}".replace('__ID__', ajusteInsumoId);
        let btn = $(this);
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

        $.ajax({
            url: url,
            method: 'POST',
            data: {
                _token: "{{ csrf_token() }}",
                _method: 'DELETE'
            },
            success: function() {
                btn.prop('disabled', false).html('<i class="fa fa-trash"></i> Quitar ajuste');
                let fila = $('#tabla-precios tr[data-id="' + ajusteInsumoId + '"]');
                pintarFilaAjuste(fila, null, null, null);
                $('#modalAjustePrecio').modal('hide');
            },
            error: function() {
                btn.prop('disabled', false).html('<i class="fa fa-trash"></i> Quitar ajuste');
                $('#ajuste_error').removeClass('d-none').html('No se pudo quitar el ajuste.');
            }
        });
    });
});
</script>

<style>
    .text-orange { color: #e67e22 !important; }
    .contenedor-edicion { min-width: 120px; }
    .ajuste-cell { min-width: 110px; }
    .badge-ajuste { font-size: 0.72rem; font-weight: 700; }
</style>
@endsection