@extends('layouts.app')

@section('title') Registrar Venta @endsection

@section('content')
<style>
    /* Tus estilos originales preservados */
    .select2-results__option { padding: 10px !important; border-bottom: 1px solid #eee; }
    .select2-results__option--highlighted { background-color: #f8f9fa !important; color: #000 !important; }
    .select2-container--bootstrap4 .select2-selection--single { height: calc(2.25rem + 2px) !important; }
    .badge-price { font-size: 11px !important; padding: 4px 8px; margin-right: 5px; }

    /* Ajustes Mobile First */
    @media (max-width: 768px) {
        .app-title h1 { font-size: 1.2rem; }
        .tile { margin-bottom: 10px; padding: 15px; }
        #tabla-ventas thead { display: none; }
        #tabla-ventas tr { display: block; border: 1px solid #dee2e6; margin-bottom: 10px; border-radius: 5px; padding: 10px; }
        #tabla-ventas td { display: flex; justify-content: space-between; align-items: center; border: none !important; padding: 5px 0 !important; text-align: right; }
        #tabla-ventas td:before { content: attr(data-label); font-weight: bold; float: left; text-transform: uppercase; font-size: 0.8rem; color: #666; }
        .monto-pago { font-size: 1.1rem; height: 45px; }
    }

    @keyframes pulse-red {
      0% { background-color: #ff3b3b; color: white; transform: scale(1); }
      50% { background-color: #c00; color: white; transform: scale(1.02); }
      100% { background-color: #ff3b3b; color: white; transform: scale(1); }
    }

    .pos-compact .app-title { padding: 10px 20px; margin-bottom: 12px; }
    .pos-compact .tile { padding: 12px 15px; margin-bottom: 12px; }

    /* Grilla densa con scroll */
    @media (min-width: 992px) {
        .grid-venta { max-height: calc(100vh - 430px); min-height: 240px; overflow-y: auto; }
    }
    #tabla-ventas thead { position: sticky; top: 0; z-index: 2; }
    #tabla-ventas td { padding: .4rem .6rem; vertical-align: middle; }
    #tabla-ventas tbody tr.fila-venta:hover { background: #eef6ff; }
    #tabla-ventas tbody tr.fila-venta.seleccionada { background: #d6ebff; outline: 2px solid #007bff; outline-offset: -2px; }
    .change-cant { font-weight: bold; font-size: 1rem; }

    /* Barra de totales fija */
    .barra-totales { position: sticky; bottom: 0; z-index: 100; background: #212529; color: #fff;
        padding: 10px 20px; border-radius: 6px; margin-top: 10px; box-shadow: 0 -4px 12px rgba(0,0,0,.25); }
    .bt-item small { display: block; color: #adb5bd; font-size: .7rem; letter-spacing: .5px; }
    .bt-total { font-size: 2rem; font-weight: 700; line-height: 1; }
    .barra-totales { flex-wrap: wrap; }
    .barra-totales kbd { background: #343a40; color: #fff; border: 1px solid #495057; padding: 2px 6px; border-radius: 3px; font-size: .75rem; }
</style>

<main class="app-content pos-compact">
    <div class="app-title">
        <div>
            <h1 class="h4 mb-0"><i class="fa fa-shopping-cart"></i> SAYER - POS</h1>
            <p class="mb-0">Sede: <strong>{{ $local->nombre }}</strong> | Responsable: <strong>{{ $caja->user->name }}</strong></p>
        </div>
        <div class="text-right">
            <span class="badge badge-warning p-2" style="font-size: 1rem;">
                TASA BCV: <strong>{{ number_format($tasa_bcv, 2) }} Bs.</strong>
            </span>
        </div>
    </div>
    <div class="row">
      <div class="col-lg-12">
        <div class="basic-tb-hd text-center">            
            @include('layouts.partials.flash-messages')
            
            {{-- Errores de validación --}}
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul style="margin-bottom: 0;">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
      </div>
    </div>

    @if(Gate::denies('operar-caja'))
        <div class="tile"><div class="alert alert-danger mb-0">No tienes permisos para vender.</div></div>
    @else
    <form action="{{ route('ventas.store') }}" method="POST" id="venta-form">
        @csrf
        <input type="hidden" id="tasa_referencial" value="{{ $tasa_bcv ?? 1 }}">
        {{-- PUNTO 5: Campo oculto para el PIN de autorización --}}
        <input type="hidden" name="pin_autorizacion" id="pin_autorizacion">
        <input type="hidden" name="monto_excedente" id="monto_excedente_hidden" value="0">
        <input type="hidden" name="id_caja" id="id_caja" value="{{$caja->id}} ">
        <div class="row">
            <div class="col-md-12">
                <div class="tile">
                    <div class="row">

                        {{-- CLIENTE --}}
                        <div class="col-md-4">
                            <div class="form-group mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="font-weight-bold mb-0">
                                        <i class="fa fa-user"></i> Cliente
                                        <span id="info_cliente" style="display: none; margin-left: 10px; vertical-align: middle;">
                                            <span class="badge badge-light border text-muted px-2 py-1" style="font-size: 0.85rem; font-weight: normal;">
                                                Límite: $<span id="cliente_limite">0</span>
                                            </span>
                                            <span id="cliente_deuda_container" style="display: none;">
                                                <span class="badge badge-danger px-2 py-1 shadow-sm" style="font-size: 0.85rem;">
                                                    Deuda: $<span id="cliente_deuda">0</span>
                                                </span>
                                            </span>
                                        </span>
                                    </label>
                                    <button class="btn btn-primary btn-sm" title="Agregar un nuevo cliente" type="button" data-toggle="modal" data-target="#modalClienteRapido">
                                        <i class="fa fa-user-plus"></i>
                                    </button>
                                </div>

                                <select name="id_cliente" id="id_cliente" class="form-control select2" required>
                                    <option value="">Seleccione cliente...</option>
                                    @foreach($clientes as $cliente)
                                        {{-- PUNTO 1: Data-deuda agregado --}}
                                        <option value="{{ $cliente->id }}"
                                            data-limite="{{ $cliente->limite_credito }}"
                                            data-deuda="{{ $cliente->saldo_pendiente_total ?? 0 }}">
                                            {{ $cliente->nombre }} ({{ $cliente->identificacion }}){{ !empty($cliente->alias) ? ' - Alias: ' . $cliente->alias : '' }}
                                        </option>
                                    @endforeach
                                </select>

                                {{-- Info de deuda para el cajero --}}
                                <small id="info_deuda_cliente" class="form-text text-danger font-weight-bold"></small>
                            </div>
                        </div>

                        {{-- CAPTURA + BUSCADOR --}}
                        <div class="col-md-8">
                            <div class="row">

                                {{-- Código / Escáner --}}
                                <div class="col-md-5">
                                    <div class="form-group mb-2">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="font-weight-bold text-success mb-0">
                                                <i class="fa fa-barcode"></i> Código / Escáner
                                            </label>
                                            <small class="text-muted">Enter agrega · 3*código = cantidad</small>
                                        </div>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text bg-success text-white"><i class="fa fa-barcode"></i></span>
                                            </div>
                                            <input type="text" id="captura_codigo" class="form-control"
                                                   placeholder="Escanee o escriba el serial"
                                                   autocomplete="off" autofocus>
                                            <div class="input-group-append">
                                                <button type="button" class="btn btn-outline-success" id="btnAbrirCamara" title="Escanear con la cámara">
                                                    <i class="fa fa-camera"></i> Cámara
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Buscador de insumos --}}
                                <div class="col-md-7">
                                    <div class="form-group mb-2">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <label class="font-weight-bold text-primary mb-0">
                                                <i class="fa fa-search"></i> Buscador de Insumos
                                            </label>
                                            @can('crear-configuracion')
                                                <button class="btn btn-primary btn-sm" title="Agregar un nuevo insumo" type="button" data-toggle="modal" data-target="#modalInsumoRapido">
                                                    <i class="fa fa-cubes"></i><i class="fa fa-plus ml-1" style="font-size: 0.75rem; vertical-align: super;"></i>
                                                </button>
                                            @endcan
                                        </div>
                                        <select id="buscador_insumos" class="form-control select2-custom">
                                            <option value="">Buscar por producto, descripción o serial...</option>
                                        </select>
                                    </div>
                                </div>

                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="tile">
                    <h3 class="tile-title text-primary">Detalle de la Venta</h3>
                    <div class="table-responsive grid-venta">
                        <table class="table table-sm table-bordered table-hover" id="tabla-ventas">
                            <thead class="bg-primary text-white">
                                <tr>
                                    <th>Producto</th>
                                    <th width="100px">Cant.</th>
                                    <th>Precio ($)</th>
                                    <th>Subtotal ($)</th>
                                    <th width="40px"></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    {{-- MODAL DE COBRO --}}
    <div class="modal fade" id="modalCobro" tabindex="-1" role="dialog" data-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white py-2">
                    <h5 class="modal-title"><i class="fa fa-money"></i> Cobro</h5>
                    <button type="button" class="close text-white" data-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>
                <div class="modal-body">

                    {{-- TOTAL A PAGAR --}}
                    <div class="bg-dark text-white text-center p-3 rounded shadow mb-3">
                        <h6 class="mb-1 text-muted small">TOTAL A PAGAR</h6>
                        <div id="contenedor_referencia_original" style="display: none; line-height: 1.2;" class="mb-2">
                            <div class="text-muted small" style="text-decoration: line-through;">
                                Antes: <span id="antes_usd">$ 0.00</span>
                            </div>
                            <div class="text-success small font-weight-bold">
                                ¡Ahorras: <span id="ahorro_usd">$ 0.00</span>!
                            </div>
                        </div>
                        <h1 id="total_final_usd" class="display-4 font-weight-bold mb-0">$ 0.00</h1>
                        <p id="total_final_bs" class="text-warning mb-0" style="font-size: 1.4rem;">0.00 Bs</p>
                    </div>

                    {{-- DESCUENTO --}}
                    <div class="form-group mb-3 p-3 border rounded shadow-sm" id="contenedor_descuento"
                         style="background-color: {{ $ofertasActivas ? '#eef9ff' : '#f8f9fa' }};
                                border: 1px solid {{ $ofertasActivas ? '#b3e5fc' : '#dee2e6' }};
                                transition: all 0.3s ease;">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="small font-weight-bold {{ $ofertasActivas ? 'text-info' : 'text-primary' }} mb-0">
                                <i class="fa fa-tag"></i> Descuento Factura
                            </label>
                            @if($ofertasActivas)
                                <span class="badge badge-info shadow-sm" style="font-size: 0.7rem; letter-spacing: 0.5px;">
                                    <i class="fa fa-star"></i> PROMO: {{ strtoupper($motivoOferta) }}
                                </span>
                            @else
                                <span class="badge badge-light text-muted border" style="font-size: 0.65rem;">
                                    Modo Estándar
                                </span>
                            @endif
                        </div>
                        <select id="porcentaje_descuento" name="porcentaje_descuento"
                                class="form-control form-control-sm {{ $ofertasActivas ? 'border-info' : 'border-primary' }}"
                                style="font-weight: bold; height: 35px;"
                                {{ $ofertasActivas ? '' : 'disabled' }}>
                            <option value="0">Sin descuento (0%)</option>
                            @foreach($descuentos as $desc)
                                <option value="{{ $desc }}">{{ $desc }}% de descuento</option>
                            @endforeach
                        </select>
                        <div class="mt-2 d-flex align-items-center">
                            <i class="fa fa-info-circle mr-1 {{ $ofertasActivas ? 'text-info' : 'text-muted' }}" style="font-size: 0.8rem;"></i>
                            <small id="info-descuento" class="text-muted d-block" style="font-size: 0.7rem; line-height: 1.2;">
                                @if($ofertasActivas)
                                    Esta promoción permite aplicar descuentos a cualquier método de pago.
                                @else
                                    Descuento restringido: Solo se activa con pagos en divisas (Dólares/Zelle).
                                @endif
                            </small>
                        </div>
                    </div>

                    {{-- MÉTODOS DE PAGO --}}
                    <div class="panel-bloqueable">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="small font-weight-bold">Efectivo $</label>
                                    <input type="number" step="0.01" name="pago_usd_efectivo" class="form-control monto-pago" value="0">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="small font-weight-bold">Efectivo Bs</label>
                                    <input type="number" step="0.01" name="pago_bs_efectivo" class="form-control monto-pago" value="0">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="small font-weight-bold">Zelle ($)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="pago_zelle_usd" class="form-control monto-pago" value="0">
                                        <div class="input-group-append">
                                            <button class="btn btn-warning" type="button" onclick="solicitarReferencia('pago_zelle_usd')">
                                                <i class="fa fa-key"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="referencia_zelle" id="referencia_zelle">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="small font-weight-bold">Punto / Biopago (Bs)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="pago_punto_bs" class="form-control monto-pago" value="0">
                                        <div class="input-group-append">
                                            <span class="input-group-text bg-primary text-white"><i class="fa fa-credit-card"></i></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="small font-weight-bold">Pago Móvil / Transf. (Bs)</label>
                                    <div class="input-group">
                                        <input type="number" step="0.01" name="pago_pagomovil_bs" class="form-control monto-pago" value="0">
                                        <div class="input-group-append">
                                            <button class="btn btn-info" type="button" onclick="solicitarReferencia('pago_pagomovil_bs')">
                                                <i class="fa fa-university"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="referencia_pagomovil" id="referencia_pagomovil">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- RESTA / EXCEDENTE --}}
                    <div class="alert alert-secondary mb-2 p-2">
                        <div class="d-flex justify-content-between">
                            <div class="text-center">
                                <small class="d-block text-muted">Resta $</small>
                                <strong id="display_restante_usd" class="text-danger">$ 0.00</strong>
                            </div>
                            <div class="text-center">
                                <small class="d-block text-muted">Resta Bs</small>
                                <strong id="display_restante_bs" class="text-danger">0.00 Bs</strong>
                            </div>
                        </div>
                        <div id="contenedor_excedente" class="text-center mt-1" style="display:none; border-top: 1px solid #ccc;">
                            <small class="text-muted">Excedente:</small>
                            <strong id="display_excedente_usd" class="text-success">$ 0.00</strong>
                        </div>
                    </div>

                    {{-- ABONO --}}
                    <div id="seccion_abono_excedente" class="form-group mt-3 p-3 bg-light rounded border" style="display: none;">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="pago_excedente_abono" name="pago_excedente_abono">
                            <label class="custom-control-label font-weight-bold text-info" for="pago_excedente_abono">
                                <i class="fa fa-hand-holding-usd"></i> ¿Registrar el excedente a favor del cliente?
                            </label>
                        </div>
                        <small class="form-text text-muted">
                            El excedente de $<span id="monto_a_abonar">0.00</span> <span id="destino_excedente"></span>
                        </small>
                    </div>

                    {{-- CRÉDITO --}}
                    <div class="toggle-flip mt-2">
                        <label>
                            <input type="checkbox" id="switchCredito" name="es_credito">
                            <span class="flip-indictor" data-toggle-on="CRÉDITO" data-toggle-off="CONTADO">A Crédito</span>
                        </label>
                    </div>
                    <div id="seccion_credito" style="display: none;" class="mt-2 p-2 border border-danger rounded text-center">
                        <input type="hidden" name="monto_credito_usd" id="monto_credito_usd" value="0">
                        <span class="badge badge-danger">Monto a Crédito: $<span id="label_monto_credito">0.00</span></span>
                        <small id="error_limite" class="text-danger d-block mt-1" style="display:none;"></small>
                    </div>

                    {{-- PRESUPUESTO --}}
                    <div class="form-group mt-3 p-2 bg-light border rounded text-center">
                        <div class="toggle-flip">
                            <label>
                                <input type="checkbox" id="switchPresupuesto" name="es_presupuesto" value="1">
                                <span class="flip-indictor" data-toggle-on="PRESUPUESTO" data-toggle-off="VENTA">Modo</span>
                            </label>
                        </div>
                        <small class="form-text text-muted mt-1" style="font-size: 0.75rem;">
                            Activa para emitir cotización (sin afectar caja ni inventario).
                        </small>
                    </div>

                    {{-- OBSERVACIÓN --}}
                    <div class="form-group mt-3">
                        <label for="observacion" class="font-weight-bold text-muted mb-1">
                            <i class="fa fa-commenting-o"></i> Observación / Notas de la venta:
                        </label>
                        <textarea name="observacion" id="observacion" rows="2" class="form-control"
                            placeholder="Ej: Incluye 2 productos no registrados, nota de entrega, etc. (Opcional)"></textarea>
                    </div>

                </div>
                <div class="modal-footer justify-content-between">
                    <small class="text-muted"><kbd>Enter</kbd> siguiente · <kbd>Ctrl+Enter</kbd> finalizar · <kbd>Esc</kbd> cerrar</small>
                    <div>
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success btn-lg" id="btn-finalizar" disabled>
                            <i class="fa fa-check-circle"></i> FINALIZAR VENTA
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="barra-totales" id="barraTotales">
        <div class="d-flex flex-wrap align-items-center justify-content-between">
            <div class="atajos-pos d-none d-lg-flex flex-wrap" style="width: 100%; gap: 12px; margin-bottom: 6px; font-size: .78rem; color: #adb5bd;">
                <span><kbd>F1</kbd> Cliente</span>
                <span><kbd>F2</kbd> Escáner</span>
                <span><kbd>F4</kbd> Buscar</span>
                <span><kbd>F6</kbd> Descuento</span>
                <span><kbd>F8</kbd> Crédito</span>
                <span><kbd>F9</kbd> Presupuesto</span>
                <span><kbd>F12</kbd> Cobrar</span>
                <span><kbd>↑↓</kbd> Mover</span>
                <span><kbd>Supr</kbd> Quitar</span>
            </div>
            <div class="bt-item">
                <small>ÍTEMS</small>
                <div class="bt-total" id="bt_items">0</div>
            </div>
            <div class="bt-item">
                <small>TOTAL USD</small>
                <div class="bt-total text-success" id="bt_usd">0.00</div>
            </div>
            <div class="bt-item">
                <small>TOTAL BS</small>
                <div class="bt-total text-warning" id="bt_bs">0.00 Bs</div>
            </div>
            <button type="button" class="btn btn-success btn-lg" id="btnIrCobro">
                <i class="fa fa-money"></i> Ir a cobro
            </button>
        </div>
    </div>
    </form>
    @endif
</main>
@include('ventas.modal_insumo')
{{-- PUNTO 5: Modales de Seguridad --}}
<div class="modal fade" id="modalAvisoAutorizacion" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content text-center">
            <div class="modal-body p-4">
                <i class="fa fa-lock fa-3x text-warning mb-3"></i>
                <h5>Autorización Requerida</h5>
                <p class="small">Esta operación requiere el PIN del supervisor para continuar.</p>
                <button type="button" class="btn btn-warning btn-block" id="btnIrAPin">Ingresar PIN</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal para ingresar PIN (Alternativa a SweetAlert si prefieres modal fijo) --}}
<div class="modal fade" id="modalIngresoPin" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white p-2 justify-content-center">
                <h6 class="mb-0">INGRESE PIN JEFE</h6>
            </div>
            <div class="modal-body">
                <input type="password" id="pin_input_field" class="form-control text-center" maxlength="6" style="font-size: 2rem; letter-spacing: 10px;">
            </div>
            <div class="modal-footer p-1">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary btn-sm" id="btnValidarPin">Confirmar</button>
            </div>
        </div>
    </div>
</div>

{{-- PUNTO 5: Modal Confirmación Resumen --}}
<div class="modal fade" id="modalConfirmarVenta" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fa fa-shopping-cart"></i> Confirmar Transacción</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                {{-- TIPO DE DOCUMENTO --}}
                <div class="form-group text-center mb-3">
                    <label class="small font-weight-bold text-muted">TIPO DE DOCUMENTO</label>
                    <div class="btn-group btn-group-toggle w-100" data-toggle="buttons">
                        <label class="btn btn-outline-secondary active">
                            <input type="radio" name="tipo_documento" id="tipo_nota_si" value="nota_entrega" checked>
                            <i class="fa fa-check"></i> Sí, Nota de Entrega
                        </label>
                        <label class="btn btn-outline-secondary">
                            <input type="radio" name="tipo_documento" id="tipo_nota_no" value="sin_documento">
                            <i class="fa fa-times"></i> No, sin documento
                        </label>
                        <label class="btn btn-outline-primary" id="btn_tipo_factura">
                            <input type="radio" name="tipo_documento" id="tipo_factura" value="factura">
                            <i class="fa fa-file-invoice-dollar"></i> Factura Fiscal
                        </label>
                    </div>
                    <input type="hidden" name="tipo_documento_hidden" id="tipo_documento_hidden" value="nota_entrega">
                    <input type="hidden" name="correlativo_nota" id="correlativo_nota" value="{{ $correlativo_sugerido }}">
                </div>

                <div class="text-center mb-3">
                    <h6 class="text-muted">TOTAL A COBRAR</h6>
                    <h2 id="confirm_total_usd" class="font-weight-bold text-dark">$ 0.00</h2>
                    <h5 id="confirm_total_bs" class="text-secondary">0.00 Bs</h5>
                </div>

                {{-- SECCIÓN DESCUENTO --}}
                <div id="confirm_seccion_descuento" class="text-center mb-3 p-2 bg-light rounded" style="display: none;">
                    <div class="text-muted small" style="text-decoration: line-through;">
                        Antes: <span id="confirm_antes_usd">$ 0.00</span>
                    </div>
                    <div class="text-success font-weight-bold">
                        Descuento <span id="confirm_porcentaje">0</span>%: 
                        -<span id="confirm_descuento_usd">$ 0.00</span>
                    </div>
                </div>

                {{-- SECCIÓN IVA (SIEMPRE VISIBLE) --}}
                <div id="confirm_seccion_iva" class="mb-3 p-2 bg-light rounded border border-info">
                    <h6 class="text-info font-weight-bold text-center mb-2">
                        <i class="fa fa-calculator"></i> DETALLE FISCAL
                    </h6>
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <td class="text-muted">Base Imponible:</td>
                            <td class="text-right font-weight-bold">
                                <span id="confirm_base_imponible_bs">0.00</span> Bs
                            </td>
                        </tr>
                        <tr>
                            <td class="text-muted">IVA (16%):</td>
                            <td class="text-right font-weight-bold text-info">
                                <span id="confirm_iva_bs">0.00</span> Bs
                            </td>
                        </tr>
                    </table>
                </div>

                <table class="table table-sm table-bordered">
                    <tr class="bg-light">
                        <th>Método / Concepto</th>
                        <th class="text-right">Monto</th>
                    </tr>
                    <tr><td>Efectivo USD</td><td id="confirm_p_usd" class="text-right">$ 0.00</td></tr>
                    <tr><td>Efectivo BS</td><td id="confirm_p_bs_efec" class="text-right">0.00 Bs</td></tr>
                    <tr><td>Zelle</td><td id="confirm_p_zelle" class="text-right">$ 0.00</td></tr>
                    <tr><td>Punto / Biopago</td><td id="confirm_p_punto" class="text-right">0.00 Bs</td></tr>
                    <tr><td>Pago Móvil</td><td id="confirm_p_pm" class="text-right">0.00 Bs</td></tr>
                    <tr id="fila_confirm_abono" style="display:none;" class="table-info">
                        <td class="font-weight-bold">Abono a Deuda</td>
                        <td id="confirm_monto_abono" class="text-right font-weight-bold">$ 0.00</td>
                    </tr>
                    <tr id="fila_confirm_credito" style="display:none;" class="table-danger">
                        <td class="font-weight-bold">Monto a CRÉDITO</td>
                        <td id="confirm_monto_credito" class="text-right font-weight-bold">$ 0.00</td>
                    </tr>
                </table>

                <div class="alert alert-warning text-center">
                    <p class="mb-0 small">¿Está seguro que desea procesar esta venta? <br><strong>Esta acción no se puede deshacer.</strong></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success btn-lg" id="btnProcesarVentaFinal">
                    <i class="fa fa-check"></i> SÍ, PROCESAR VENTA
                </button>
            </div>
        </div>
    </div>
</div>


<!-- ESCANER DE LA CAMARA -->
<div class="modal fade" id="modalCamara" tabindex="-1" role="dialog" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title"><i class="fa fa-camera"></i> Escáner con cámara</h6>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-2 text-center">
                <div id="lector_camara" style="width: 100%; min-height: 240px; background: #000;"></div>
                <p id="camaraMsg" class="small text-muted mt-2 mb-0">
                    Acerca el código de barras a unos 15-30 cm, con buena luz. Se pueden escanear varios productos seguidos.
                </p>
            </div>
            <div class="modal-footer py-1">
                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
{{-- PUNTO 3: Registro Rápido (Campos estrictos) --}}
<div class="modal fade" id="modalClienteRapido" role="dialog" aria-modal="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fa fa-user-plus"></i> Registro Rápido de Cliente</h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="formClienteRapido">
                <div class="modal-body">
                    <input type="hidden" name="id_local" value="{{ $local->id }}">
                    
                    <div class="form-group">
                        <label>Identificación (Cédula/RIF)</label>
                        <input type="text" name="identificacion" class="form-control" required placeholder="V-12345678" maxlength="10">
                    </div>
                    <div class="form-group">
                        <label>Nombre Completo / Razón Social</label>
                        <input type="text" name="nombre" class="form-control" required placeholder="Juan Perez">
                    </div>
                    <div class="form-group">
                        <label>Alias</label>
                        <input type="text" name="alias" class="form-control" placeholder="Juancho">
                    </div>
                    <div class="form-group">
                        <label>Teléfono (Opcional)</label>
                        <input type="text" name="telefono" class="form-control" placeholder="0412-1234567">
                    </div>
                    @can('gestionar-creditos-avanzado')
                    <div class="form-group">
                        <label>Límite de Crédito ($)</label>
                        <input type="number" step="0.01" min="0" name="limite_credito" class="form-control" value="1000">
                    </div>
                    @endcan
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="btnGuardarCliente">
                        <i class="fa fa-save"></i> Guardar Cliente
                    </button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Dinámico para Impresión de Documentos (Factura / Nota de Entrega) -->
<div class="modal fade" id="modalImprimirDocumento" data-backdrop="static" data-keyboard="false" tabindex="-1" role="dialog" aria-labelledby="modalImprimirLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="modalImprimirLabel">
          <i class="fa fa-print"></i> Venta Procesada Exitosamente
        </h5>
      </div>
      <div class="modal-body text-center py-4">
        <i class="fa fa-file-text-o fa-4x text-success mb-3"></i>
        <h4 id="modal_titulo_doc">Documento generado</h4>
        <h3 class="text-primary"><strong id="modal_codigo_doc"></strong></h3>
        <p class="text-muted mt-2">¿Desea imprimir el comprobante / ticket de esta venta?</p>
      </div>
      <div class="modal-footer justify-content-center">
        <!-- Botón para Confirmar e Imprimir -->
        <a href="#" id="btn_confirmar_impresion" target="_blank" class="btn btn-primary btn-lg">
          <i class="fa fa-print"></i> Imprimir Ticket
        </a>
        
        <!-- Botón para Cancelar u Omitir -->
        <button type="button" class="btn btn-secondary btn-lg" data-dismiss="modal">
          <i class="fa fa-times"></i> Omitir / Cancelar
        </button>
      </div>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
$(document).ready(function() {
    'use strict';

    const TASA = parseFloat($('#tasa_referencial').val()) || 1;
    let detalleVentas = [];
    window.subtotalSinDescuento = 0; // Subtotal antes de descuento GLOBAL de factura
    window.subtotalSinDescuentoBs = 0;
    $(document).on('focus', '.change-cant', function () { this.select(); });
    // ==========================================================
    // 1. CONFIGURACIÓN ÚNICA DE SELECT2 (Buscador de Insumos)
    // ==========================================================
    function esc(s) {
        return $('<div>').text(s == null ? '' : s).html();
    }

    function formatRepo(repo) {
        if (repo.loading) return repo.text;
        if (!repo.id) return repo.text;

        let precioBCV = parseFloat(repo.bcv) || 0;
        let precioBS = parseFloat(repo.bs) || 0;
        let stock = parseInt(repo.stock) || 0;
        let enOferta = parseInt(repo.en_oferta) === 1;
        let precioOferta = parseFloat(repo.precio_oferta) || 0;
        let pctDesc = parseFloat(repo.porcentaje_descuento) || 0;

        let preciosHtml = (enOferta && pctDesc > 0) ? `
            <span class='badge badge-success'>BCV: <del>$${precioBCV.toFixed(2)}</del> <strong>$${precioOferta.toFixed(2)}</strong></span>
            <span class='badge badge-warning text-dark'><i class="fa fa-tag"></i> -${pctDesc}%</span>
            <span class='badge badge-primary'>BS: ${(precioOferta * TASA).toFixed(2)} Bs</span>
        ` : `
            <span class='badge badge-success'>BCV: $${precioBCV.toFixed(2)}</span>
            <span class='badge badge-primary'>BS: ${precioBS.toFixed(2)} Bs</span>
        `;

        return $(`
            <div class='select2-result-repository clearfix'>
                <div class='d-flex justify-content-between'>
                    <span class='font-weight-bold text-dark'>${esc(repo.text)}</span>
                    <small class='text-muted'>${esc(repo.serial)}</small>
                </div>
                <div class='text-muted small mb-1'>${esc(repo.descripcion || 'Sin descripción')}</div>
                <div class='d-flex flex-wrap' style='gap: 5px;'>
                    ${preciosHtml}
                    <span class='badge ${stock > 0 ? 'badge-dark' : 'badge-danger'}'>📦 Stock: ${stock}</span>
                </div>
            </div>
        `);
    }

    if ($('#buscador_insumos').hasClass("select2-hidden-accessible")) {
        $('#buscador_insumos').select2('destroy');
    }

    $('#buscador_insumos').select2({
        theme: 'bootstrap4',
        width: '100%',
        placeholder: 'Buscar por producto, descripción o serial...',
        minimumInputLength: 1,
        language: {
            inputTooShort: () => 'Escribe para buscar...',
            searching: () => 'Buscando...',
            noResults: () => 'Sin resultados',
            errorLoading: () => 'No se pudo cargar la búsqueda'
        },
        ajax: {
            url: "{{ route('ventas.buscar_insumos') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term }),
            processResults: data => ({ results: data.results })
        },
        templateResult: formatRepo,
        templateSelection: repo => repo.text,
        escapeMarkup: m => m
    });

    // ==========================================================
    // 2. AGREGAR PRODUCTO AL CARRITO (Con lógica de Promoción)
    // ==========================================================
    function agregarAlCarrito(ds, cantidad) {
        cantidad = parseInt(cantidad) || 1;
        let id = String(ds.id);
        let stock = parseInt(ds.stock) || 0;

        if (stock <= 0) {
            Swal.fire('Sin Stock', 'No hay existencias de este producto', 'error');
            return false;
        }

        let producto = ds.producto || ds.text;
        let descripcion = ds.descripcion || '';
        let precioBaseBcv = parseFloat(ds.bcv) || 0;
        let enOferta = parseInt(ds.en_oferta) === 1;
        let precioOferta = parseFloat(ds.precio_oferta) || 0;
        let porcentajeDescuento = parseFloat(ds.porcentaje_descuento) || 0;
        let promocionReglaId = ds.promocion_regla_id ? parseInt(ds.promocion_regla_id) : null;

        let precio_bcv = (enOferta && precioOferta > 0) ? precioOferta : precioBaseBcv;
        let precio_bs = precio_bcv * TASA;

        let existe = detalleVentas.find(item => item.id === id);
        if (existe) {
            if (existe.cantidad + cantidad > stock) {
                Swal.fire('Límite de Stock', 'No puedes agregar más de lo disponible (' + stock + ')', 'warning');
                return false;
            }
            existe.cantidad += cantidad;
        } else {
            if (cantidad > stock) {
                Swal.fire('Límite de Stock', 'Solo hay ' + stock + ' disponibles', 'warning');
                return false;
            }
            detalleVentas.push({
                id, producto, descripcion, precio_bcv, precio_bs,
                cantidad: cantidad, stock,
                promocion_regla_id: promocionReglaId,
                porcentaje_descuento_aplicado: enOferta ? porcentajeDescuento : 0
            });
        }

        renderTabla();
        return true;
    }

    function enfocarCaptura() {
        setTimeout(function () { $('#captura_codigo').trigger('focus').select(); }, 60);
    }

    function abrirBuscador() {
        $('#buscador_insumos').select2('open');
        setTimeout(function () {
            $('.select2-search__field').trigger('focus');
        }, 60);
    }

    $('#buscador_insumos').on('select2:select', function(e) {
        agregarAlCarrito(e.params.data, 1);
        $(this).val(null).trigger('change');
        enfocarCaptura();
    });

    function inputBusquedaInsumos() {
        let s2 = $('#buscador_insumos').data('select2');
        if (!s2 || !s2.$dropdown) return $();
        return s2.$dropdown.find('input.select2-search__field');
    }
    // Al abrir el select2, llevar el cursor al campo de búsqueda
    $('#buscador_insumos').on('select2:open', function () {
        setTimeout(function () {
            let $input = inputBusquedaInsumos();
            if ($input.length) {
                $input.trigger('focus');
            }
        }, 120);
        setTimeout(function () {
            let a = document.activeElement;
            console.log('foco en:', a.tagName, a.className, a.id);
        }, 200);
    }); 
    //guardian de teclado
    $(document).on('keydown', function (e) {
        let s2 = $('#buscador_insumos').data('select2');
        if (!s2 || !s2.$dropdown) return;

        let $contenedor = $('#buscador_insumos').next('.select2-container');
        if (!$contenedor.hasClass('select2-container--open')) return;

        let $input = s2.$dropdown.find('input.select2-search__field');
        if (!$input.length) return;

        // Si el navegador ya está escribiendo en el input, no interferir
        if (document.activeElement === $input[0]) return;

        if (e.ctrlKey || e.altKey || e.metaKey) return;
        if (/^F\d+$/.test(e.key)) return;

        if (e.key === 'Backspace') {
            e.preventDefault();
            let v = $input.val();
            $input.val(v.slice(0, -1)).trigger('input');
            return;
        }

        if (e.key === 'Enter') {
            let $hl = s2.$dropdown.find('.select2-results__option--highlighted');
            if ($hl.length) {
                e.preventDefault();
                $hl.trigger('mouseup');
            }
            return;
        }

        if (e.key.length === 1) {
            e.preventDefault();
            $input.val($input.val() + e.key).trigger('input');
        }
    });
    // Enter, Espacio o flecha abajo abren el buscador cuando tiene el foco
    $(document).on('keydown', '.select2-selection--single', function (e) {
        let $contenedor = $(this).closest('.select2-container');
        let esInsumos = $contenedor.prev('select').attr('id') === 'buscador_insumos';
        if (!esInsumos) return;

        if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
            e.preventDefault();
            $('#buscador_insumos').select2('open');
        }
    });



    let capturando = false;

    function toastCaptura(icon, title) {
        Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title,
                    showConfirmButton: false, timer: 1800 });
    }

    function pitido() {
        try {
            let ctx = new (window.AudioContext || window.webkitAudioContext)();
            let osc = ctx.createOscillator();
            osc.frequency.value = 1000;
            osc.connect(ctx.destination);
            osc.start();
            setTimeout(function () { osc.stop(); ctx.close(); }, 120);
        } catch (e) {}
    }

    function procesarCodigo(raw, desdeCamara) {
        raw = (raw || '').trim();
        if (!raw || capturando) return;

        let cantidad = 1;
        let term = raw;
        let m = raw.match(/^(\d+)\s*\*\s*(.+)$/);
        if (m) {
            cantidad = parseInt(m[1]);
            term = m[2].trim();
        }

        capturando = true;
        let $campo = $('#captura_codigo');

        $.getJSON("{{ route('ventas.buscar_insumos') }}", { q: term })
            .done(function(resp) {
                let lista = resp.results || [];
                let exacto = lista.find(r => (r.serial || '').toLowerCase() === term.toLowerCase());
                let elegido = exacto || (lista.length === 1 ? lista[0] : null);

                if (elegido) {
                    if (agregarAlCarrito(elegido, cantidad)) {
                        $campo.val('');
                        pitido();
                        toastCaptura('success', (elegido.producto || elegido.text) + ' ×' + cantidad);
                    }
                    if (!desdeCamara) enfocarCaptura();
                } else if (lista.length > 1 && !desdeCamara) {
                    $campo.val('');
                    $('#buscador_insumos').select2('open');
                    $('.select2-search__field').val(term).trigger('input');
                } else if (lista.length > 1) {
                    toastCaptura('warning', 'Código ambiguo: ' + term);
                } else {
                    toastCaptura('error', 'No encontrado: ' + term);
                    if (!desdeCamara) $campo.select();
                }
            })
            .fail(function() {
                toastCaptura('error', 'Error al consultar el producto');
            })
            .always(function() {
                capturando = false;
            });
    }

    $('#captura_codigo').on('keydown', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        e.stopPropagation();
        procesarCodigo($(this).val(), false);
    });

    // ---------- CÁMARA ----------
    let lectorCamara = null;
    let ultimoCodigo = '';
    let ultimoTiempo = 0;

    $('#btnAbrirCamara').on('click', function() {
        if (!window.isSecureContext) {
            Swal.fire('Cámara no disponible',
                'La cámara requiere HTTPS (o localhost). Abre el sistema con una dirección segura.', 'warning');
            return;
        }
        if (typeof Html5Qrcode === 'undefined') {
            Swal.fire('Librería no cargada', 'No se pudo cargar el lector de la cámara.', 'error');
            return;
        }
        $('#modalCamara').modal('show');
    });

    $('#modalCamara').on('shown.bs.modal', function() {
        $('#camaraMsg').removeClass('text-danger').addClass('text-muted');

        Html5Qrcode.getCameras().then(function(camaras) {
            if (!camaras || !camaras.length) {
                $('#camaraMsg').removeClass('text-muted').addClass('text-danger')
                    .text('No se detectó ninguna cámara.');
                return;
            }

            lectorCamara = new Html5Qrcode('lector_camara', {
                formatsToSupport: [
                    Html5QrcodeSupportedFormats.CODE_128,
                    Html5QrcodeSupportedFormats.CODE_39,
                    Html5QrcodeSupportedFormats.EAN_13,
                    Html5QrcodeSupportedFormats.EAN_8,
                    Html5QrcodeSupportedFormats.UPC_A,
                    Html5QrcodeSupportedFormats.QR_CODE
                ]
            });

            return lectorCamara.start(
                camaras[camaras.length - 1].id,
                { fps: 10, qrbox: { width: 320, height: 140 } },
                function(texto) {
                    // Evita leer el mismo código varias veces seguidas
                    let ahora = Date.now();
                    if (texto === ultimoCodigo && ahora - ultimoTiempo < 2500) return;
                    ultimoCodigo = texto;
                    ultimoTiempo = ahora;
                    procesarCodigo(texto, true);
                },
                function() {}
            );
        }).catch(function(err) {
            $('#camaraMsg').removeClass('text-muted').addClass('text-danger')
                .text('No se pudo abrir la cámara. Revisa el permiso del navegador. (' + err + ')');
        });
    });

    $('#modalCamara').on('hidden.bs.modal', function() {
        if (lectorCamara) {
            let l = lectorCamara;
            lectorCamara = null;
            l.stop().then(function() { l.clear(); }).catch(function() {});
        }
        ultimoCodigo = '';
    });

    $('#captura_codigo').on('keydown', function(e) {
        if (e.key !== 'Enter') return;

        // Evita que el Enter envíe el formulario de venta
        e.preventDefault();
        e.stopPropagation();

        if (capturando) return;

        let raw = $(this).val().trim();
        if (!raw) return;

        // Soporta "3*SERIAL" para indicar cantidad
        let cantidad = 1;
        let term = raw;
        let m = raw.match(/^(\d+)\s*\*\s*(.+)$/);
        if (m) {
            cantidad = parseInt(m[1]);
            term = m[2].trim();
        }

        capturando = true;
        let $campo = $(this);

        $.getJSON("{{ route('ventas.buscar_insumos') }}", { q: term })
            .done(function(resp) {
                let lista = resp.results || [];
                let exacto = lista.find(r => (r.serial || '').toLowerCase() === term.toLowerCase());
                let elegido = exacto || (lista.length === 1 ? lista[0] : null);

                if (elegido) {
                    if (agregarAlCarrito(elegido, cantidad)) {
                        $campo.val('');
                        toastCaptura('success', (elegido.producto || elegido.text) + ' ×' + cantidad);
                    }
                    enfocarCaptura();
                } else if (lista.length > 1) {
                    // Varios resultados: abrir el buscador con el texto ya escrito
                    $campo.val('');
                    $('#buscador_insumos').select2('open');
                    $('.select2-search__field').val(term).trigger('input');
                } else {
                    toastCaptura('error', 'No encontrado: ' + term);
                    $campo.select();
                }
            })
            .fail(function() {
                toastCaptura('error', 'Error al consultar el producto');
            })
            .always(function() {
                capturando = false;
            });
    });

    // Foco inicial y al cerrar cualquier modal
    enfocarCaptura();
    $(document).on('hidden.bs.modal', '.modal', function () {
        enfocarCaptura();
    });

    $('#modalCobro').on('shown.bs.modal', function () {
        $('.monto-pago:first').trigger('focus').select();
    });

    $(document).on('keydown', '#modalCobro .monto-pago', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        let $campos = $('#modalCobro .monto-pago');
        let idx = $campos.index(this);
        if (idx < $campos.length - 1) {
            $campos.eq(idx + 1).trigger('focus').select();
        } else {
            $('#btn-finalizar').trigger('focus');
        }
    });

    $(document).on('keydown', function (e) {
        // Ctrl+Enter finaliza el cobro desde cualquier campo del modal
        if (e.ctrlKey && e.key === 'Enter') {
            if ($('#modalCobro').hasClass('show') && !$('#btn-finalizar').prop('disabled')) {
                e.preventDefault();
                $('#btn-finalizar').trigger('click');
            }
            return;
        }

        // Flechas y Supr en el campo de captura para mover el carrito
        if ($(e.target).is('#captura_codigo')) {
            if (e.key === 'ArrowDown') { e.preventDefault(); moverSeleccion(1); return; }
            if (e.key === 'ArrowUp')   { e.preventDefault(); moverSeleccion(-1); return; }
            if (e.key === 'Delete')    { e.preventDefault(); eliminarSeleccion(); return; }
        }

        switch (e.key) {
            case 'F1':
                e.preventDefault();
                $('#id_cliente').select2('open');
                setTimeout(function () { $('.select2-search__field').trigger('focus'); }, 60);
                break;
            case 'F2':
                e.preventDefault();
                enfocarCaptura();
                break;
            case 'F3':
            case 'F4':
                e.preventDefault();
                abrirBuscador();
                break;
            case 'F6':
                e.preventDefault();
                if (!$('#porcentaje_descuento').prop('disabled')) {
                    $('#porcentaje_descuento').trigger('focus');
                } else {
                    toastCaptura('info', 'Descuento no habilitado');
                }
                break;
            case 'F8':
                e.preventDefault();
                $('#switchCredito').trigger('click');
                break;
            case 'F9':
                e.preventDefault();
                $('#switchPresupuesto').trigger('click');
                break;
            case 'F12':
                e.preventDefault();
                if ($('#modalCobro').hasClass('show')) {
                    if (!$('#btn-finalizar').prop('disabled')) $('#btn-finalizar').trigger('click');
                } else {
                    $('#btnIrCobro').trigger('click');
                }
                break;
        }
    });

    // ==========================================================
    // 3. RENDERIZAR TABLA DE VENTAS
    // ==========================================================
    function renderTabla() {
        let html = '';
        let totalUSD = 0;

        detalleVentas.forEach((item, index) => {
            let subtotal = item.cantidad * item.precio_bcv;
            totalUSD += subtotal;

            let descHtml = item.descripcion ? `<small class="d-block text-muted" style="font-size: 11px;">${item.descripcion}</small>` : '';
            
            let badgePromo = (item.porcentaje_descuento_aplicado > 0) 
                ? `<span class="badge badge-warning" style="font-size: 9px;"><i class="fa fa-tag"></i> Promo -${item.porcentaje_descuento_aplicado}%</span>` 
                : '';

            html += `<tr class="fila-venta" data-index="${index}">
                <td data-label="Producto">
                    <strong>${item.producto}</strong> ${badgePromo}
                    ${descHtml}
                </td>
                <td data-label="Cant.">
                    <input type="number" class="form-control form-control-sm text-center change-cant" 
                        data-index="${index}" value="${item.cantidad}" min="1" max="${item.stock}" style="width: 70px; display:inline-block;">
                </td>
                <td data-label="Precio">$${item.precio_bcv.toFixed(2)}</td>
                <td data-label="Subtotal" class="font-weight-bold">$${subtotal.toFixed(2)}</td>
                <td data-label="Acción">
                    <button type="button" class="btn btn-sm btn-danger remove-item" data-index="${index}">
                        <i class="fa fa-trash"></i>
                    </button>
                </td>
                <input type="hidden" name="articulos[${index}][id_insumo]" value="${item.id}">
                <input type="hidden" name="articulos[${index}][cantidad]" value="${item.cantidad}">
                <input type="hidden" name="articulos[${index}][precio_unitario]" value="${item.precio_bcv}">
                <input type="hidden" name="articulos[${index}][promocion_regla_id]" value="${item.promocion_regla_id ?? ''}">
                <input type="hidden" name="articulos[${index}][porcentaje_descuento_aplicado]" value="${item.porcentaje_descuento_aplicado}">
                <input type="hidden" name="articulos[${index}][subtotal]" value="${subtotal.toFixed(2)}">
            </tr>`;
        });

        if (detalleVentas.length === 0) {
            html = '<tr><td colspan="5" class="text-center text-muted py-3">El carrito está vacío</td></tr>';
        }
        
        $('#tabla-ventas tbody').html(html);

        if (filaSeleccionada >= detalleVentas.length) filaSeleccionada = -1;

        actualizarTotales(totalUSD);
    }

    //observador que copia los valores cuando cambian los totales o la tabla.
    function sincronizarBarra() {
        $('#bt_usd').text($('#total_final_usd').text());
        $('#bt_bs').text($('#total_final_bs').text());
        $('#bt_items').text(detalleVentas.length);
    }

    ['#total_final_usd', '#total_final_bs', '#tabla-ventas tbody'].forEach(function (sel) {
        let el = document.querySelector(sel);
        if (el) {
            new MutationObserver(sincronizarBarra)
                .observe(el, { childList: true, characterData: true, subtree: true });
        }
    });
    sincronizarBarra();

    $('#btnIrCobro').on('click', function () {
        if (detalleVentas.length === 0) {
            Swal.fire('Carrito Vacío', 'Agrega al menos un producto antes de cobrar.', 'info');
            return;
        }
        $('#modalCobro').modal('show');
    });


    // ==========================================================
    // 4. ACTUALIZAR TOTALES (Descuento Global + Promos ya aplicadas)
    // ==========================================================
    function actualizarTotales(subtotalUSD) {
        // Guardamos el subtotal que YA incluye descuentos por producto (promociones)
        window.subtotalSinDescuento = subtotalUSD;
        let subtotalBS = subtotalUSD * TASA;
        window.subtotalSinDescuentoBs = subtotalBS;

        const ofertaGlobalActiva = {{ $ofertasActivas ? 'true' : 'false' }};
        const porcentajeDescuento = parseFloat($('#porcentaje_descuento').val()) || 0;
        
        let totalUSD = subtotalUSD;
        let totalBS = subtotalBS;
        let montoDescuentoUSD = 0;
        let montoDescuentoBS = 0;
        
        // Verificar si hay pago en divisas (para habilitar descuento manual si no hay oferta global)
        const hayPagoDivisas = (parseFloat($('input[name="pago_usd_efectivo"]').val()) || 0) > 0 
                            || (parseFloat($('input[name="pago_zelle_usd"]').val()) || 0) > 0;
        
        // APLICAR DESCUENTO GLOBAL SOBRE EL TOTAL (si aplica)
        if (porcentajeDescuento > 0 && (ofertaGlobalActiva || hayPagoDivisas)) {
            montoDescuentoUSD = subtotalUSD * (porcentajeDescuento / 100);
            montoDescuentoBS = subtotalBS * (porcentajeDescuento / 100);
            
            totalUSD = subtotalUSD - montoDescuentoUSD;
            totalBS = subtotalBS - montoDescuentoBS;
        }
        
        // Visualización del descuento global
        if (montoDescuentoUSD > 0) {
            $('#antes_usd').text('$ ' + subtotalUSD.toFixed(2));
            $('#ahorro_usd').text('$ ' + montoDescuentoUSD.toFixed(2));
            $('#contenedor_referencia_original').slideDown(200);
            $('#total_final_usd').addClass('text-success');
        } else {
            $('#contenedor_referencia_original').slideUp(200);
            $('#total_final_usd').removeClass('text-success');
        }
        
        // Display Principal
        $('#total_final_usd').text(`$ ${totalUSD.toFixed(2)}`);
        $('#total_final_bs').text(`${totalBS.toFixed(2)} Bs`);
        
        // Inputs Hidden para Backend
        if ($('#total_hidden').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="total_usd" id="total_hidden">`);
        }
        $('#total_hidden').val(totalUSD.toFixed(2));

        if ($('#total_bs_hidden').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="total_bs" id="total_bs_hidden">`);
        }
        $('#total_bs_hidden').val(totalBS.toFixed(2));
        
        if ($('#descuento_usd_hidden').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="descuento_usd" id="descuento_usd_hidden">`);
        }
        $('#descuento_usd_hidden').val(montoDescuentoUSD.toFixed(2));
        
        if ($('#descuento_bs_hidden').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="descuento_bs" id="descuento_bs_hidden">`);
        }
        $('#descuento_bs_hidden').val(montoDescuentoBS.toFixed(2));
        
        if ($('#porcentaje_descuento_hidden').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="porcentaje_descuento" id="porcentaje_descuento_hidden">`);
        }
        $('#porcentaje_descuento_hidden').val(porcentajeDescuento);

        // Reset de pagos si carrito vacío
        if (totalUSD <= 0) {
            $('.monto-pago').val('');
            $('input[name^="referencia_"]').val('');
        }

        actualizarCalculoPagos();
    }

    // ==========================================================
    // 5. CÁLCULO DE PAGOS Y VALIDACIÓN
    // ==========================================================
    function actualizarCalculoPagos() {
        let totalFacturaUSD = parseFloat($('#total_hidden').val()) || 0;

        if ($('#switchPresupuesto').is(':checked')) {
            $('#btn-finalizar')
                .prop('disabled', totalFacturaUSD <= 0)
                .attr('class', 'btn btn-warning btn-block btn-lg mt-3 shadow font-weight-bold text-dark')
                .html('<i class="fa fa-file-pdf-o"></i> GENERAR PRESUPUESTO');
            return;
        }

        let totalFacturaBs = totalFacturaUSD * TASA;

        let pUSD = parseFloat($('input[name="pago_usd_efectivo"]').val()) || 0;
        let pZelle = parseFloat($('input[name="pago_zelle_usd"]').val()) || 0;
        let pBsEfec = parseFloat($('input[name="pago_bs_efectivo"]').val()) || 0;
        let pBsPunto = parseFloat($('input[name="pago_punto_bs"]').val()) || 0;
        let pBsPM = parseFloat($('input[name="pago_pagomovil_bs"]').val()) || 0;

        let totalBsPagado = pBsEfec + pBsPunto + pBsPM;
        let totalUSDPagado = pUSD + pZelle;

        let inputActivo = document.activeElement;
        let esInputBs = inputActivo && $(inputActivo).hasClass('monto-pago') && (
            $(inputActivo).attr('name') === 'pago_bs_efectivo' ||
            $(inputActivo).attr('name') === 'pago_punto_bs' ||
            $(inputActivo).attr('name') === 'pago_pagomovil_bs'
        );

        let checkboxAbono = $('#pago_excedente_abono');
        let deudaCliente = parseFloat($('#id_cliente option:selected').data('deuda')) || 0;
        let esCredito = $('#switchCredito').is(':checked');

        // Reset visual y de campos enviados al servidor
        $('#display_restante_usd').removeClass('text-warning text-success text-danger');
        $('#display_restante_bs').removeClass('text-warning text-success text-danger');
        $('#contenedor_excedente').hide();
        $('#seccion_abono_excedente').hide();
        $('#alerta-exceso').remove();
        $('#monto_excedente_hidden').val('0');
        $('#monto_credito_usd').val('0');
        $('#label_monto_credito').text('0.00');

        let restanteUSD, restanteBs;

        if (esInputBs) {
            let totalBsEquivalentePagado = totalBsPagado + (totalUSDPagado * TASA);
            restanteBs = totalFacturaBs - totalBsEquivalentePagado;
            restanteUSD = (Math.abs(restanteBs) > 0.01) ? restanteBs / TASA : 0;
            if (Math.abs(restanteBs) <= 0.01) restanteBs = 0;
        } else {
            restanteUSD = totalFacturaUSD - totalUSDPagado - (totalBsPagado / TASA);
            if (Math.abs(restanteUSD) > 0.01) {
                restanteBs = restanteUSD * TASA;
            } else {
                restanteUSD = 0;
                restanteBs = 0;
            }
        }

        let diffUSD = Math.round(restanteUSD * 100) / 100;
        let diffBs = Math.round(restanteBs * 100) / 100;

        if (diffUSD > 0.01 || diffBs > 0.01) {
            // FALTANTE
            $('#display_restante_usd').text(`$ ${Math.abs(restanteUSD).toFixed(2)}`).addClass('text-danger');
            $('#display_restante_bs').text(`${Math.abs(restanteBs).toFixed(2)} Bs`).addClass('text-danger');

            if (esCredito) {
                $('#monto_credito_usd').val(restanteUSD.toFixed(2));
                $('#label_monto_credito').text(restanteUSD.toFixed(2));
                validarLimiteCredito(restanteUSD);
            } else {
                $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-times-circle"></i> FALTANTE');
            }

        } else if (diffUSD < -0.01 || diffBs < -0.01) {
            // EXCESO
            let excesoUSD = Math.abs(restanteUSD);
            $('#display_restante_usd').text('$ 0.00').removeClass('text-danger');
            $('#display_restante_bs').text('0.00 Bs').removeClass('text-danger');
            $('#contenedor_excedente').show();
            $('#display_excedente_usd').text(`$ ${excesoUSD.toFixed(2)}`);

            // El excedente solo puede salir de efectivo, punto y pago móvil con referencia (no de Zelle)
            let refPM = ($('#referencia_pagomovil').val() || '').trim() !== '';
            let repartible = pUSD + (pBsEfec + pBsPunto + (refPM ? pBsPM : 0)) / TASA;

            if (esCredito) {
                $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-exclamation-triangle"></i> EXCESO EN CRÉDITO');
            } else if (excesoUSD > repartible + 0.01) {
                $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-ban"></i> EXCEDENTE SOLO EN ZELLE / SIN REFERENCIA');
            } else {
                $('#seccion_abono_excedente').fadeIn();
                $('#monto_a_abonar').text(excesoUSD.toFixed(2));
                $('#destino_excedente').text(deudaCliente > 0
                    ? `se aplicará primero a su deuda en este local ($${deudaCliente.toFixed(2)}) y el resto quedará como saldo a favor.`
                    : 'quedará como saldo a favor del cliente en este local.');

                if (checkboxAbono.is(':checked')) {
                    $('#monto_excedente_hidden').val(excesoUSD.toFixed(2));
                    $('#btn-finalizar').prop('disabled', false).html('<i class="fa fa-check-circle"></i> FINALIZAR (+ EXCEDENTE)');
                } else {
                    $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-hand-paper"></i> ¿REGISTRAR EXCEDENTE?');
                }
            }

        } else {
            // EXACTO
            $('#display_restante_usd').text('$ 0.00').removeClass('text-danger');
            $('#display_restante_bs').text('0.00 Bs').removeClass('text-danger');
            $('#btn-finalizar').prop('disabled', false).html('<i class="fa fa-check-circle"></i> FINALIZAR VENTA');
        }

        // El HTML tiene #info_deuda_cliente (el JS anterior apuntaba a #aviso_deuda_cliente, que no existe)
        if (deudaCliente > 0) {
            $('#info_deuda_cliente').html(`<i class="fa fa-info-circle"></i> Deuda pendiente en este local: $${deudaCliente.toFixed(2)}`);
        } else {
            $('#info_deuda_cliente').empty();
        }
    }

    function validarLimiteCredito(monto) {
        let limite = parseFloat($('#id_cliente option:selected').data('limite')) || 0;
        let pinAutorizado = $('#pin_autorizacion').val();

        if (monto > limite && !pinAutorizado) {
            $('#error_limite').html(`<i class="fa fa-exclamation-circle"></i> Límite excedido (Máx: $${limite.toFixed(2)})`).show();
            $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-lock"></i> REQUIERE AUTORIZACIÓN');
        } else {
            $('#error_limite').hide();
            if (monto > 0) {
                $('#btn-finalizar').prop('disabled', false).html('<i class="fa fa-check-circle"></i> FINALIZAR CRÉDITO');
            }
        }
    }

    // ==========================================================
    // 6. LISTENERS DE LA TABLA
    // ==========================================================
    
    let filaSeleccionada = -1;

    function moverSeleccion(dir) {
        if (detalleVentas.length === 0) return;
        filaSeleccionada += dir;
        if (filaSeleccionada < 0) filaSeleccionada = detalleVentas.length - 1;
        if (filaSeleccionada >= detalleVentas.length) filaSeleccionada = 0;

        $('tr.fila-venta').removeClass('seleccionada');
        let $fila = $('tr.fila-venta[data-index="' + filaSeleccionada + '"]');
        $fila.addClass('seleccionada');

        let cont = document.querySelector('.grid-venta');
        if (cont && $fila.length) {
            let top = $fila[0].offsetTop - cont.offsetTop;
            if (top < cont.scrollTop || top > cont.scrollTop + cont.clientHeight - 40) {
                cont.scrollTop = top - cont.clientHeight / 2;
            }
        }
    }

    function eliminarSeleccion() {
        if (filaSeleccionada < 0 || filaSeleccionada >= detalleVentas.length) return;
        detalleVentas.splice(filaSeleccionada, 1);
        filaSeleccionada = -1;
        renderTabla();
        enfocarCaptura();
    }

    $(document).on('input', '.monto-pago', actualizarCalculoPagos);

    $(document).on('click', '.remove-item', function() {
        detalleVentas.splice($(this).data('index'), 1);
        renderTabla();
    });

    $(document).on('change', '.change-cant', function() {
        let index = $(this).data('index');
        let val = parseInt($(this).val());
        let stock = detalleVentas[index].stock;

        if (val > stock) {
            Swal.fire('Stock insuficiente', `Solo hay ${stock} disponibles`, 'warning');
            val = stock;
            $(this).val(stock);
        }
        detalleVentas[index].cantidad = val || 1;
        renderTabla();
    });

    // ==========================================================
    // 7. DESCUENTO GLOBAL
    // ==========================================================
    $('#porcentaje_descuento').on('change', function() {
        if (window.subtotalSinDescuento > 0) {
            actualizarTotales(window.subtotalSinDescuento);
        }
    });

    $(document).on('input', 'input[name="pago_usd_efectivo"], input[name="pago_zelle_usd"]', function() {
        gestionarEstadoDescuento();
    });

    function gestionarEstadoDescuento() {
        const ofertaGlobalActiva = {{ $ofertasActivas ? 'true' : 'false' }};
        if (ofertaGlobalActiva) return; 

        let dolares = parseFloat($('input[name="pago_usd_efectivo"]').val()) || 0;
        let zelle = parseFloat($('input[name="pago_zelle_usd"]').val()) || 0;
        
        const $select = $('#porcentaje_descuento');
        const $contenedor = $('#contenedor_descuento');
        const $info = $('#info-descuento');
        const teniaDescuento = parseFloat($select.val()) > 0;

        if (dolares > 0 || zelle > 0) {
            $select.prop('disabled', false);
            $contenedor.css({ 'background-color': '#fff9db', 'border-color': '#ffe066' });
            $info.html('<i class="fa fa-unlock text-warning"></i> Descuento habilitado por pago en divisas.');
        } else {
            $select.prop('disabled', true).val(0);
            $contenedor.css({ 'background-color': '#f8f9fa', 'border-color': '#dee2e6' });
            $info.text('* Se habilitará automáticamente al ingresar Dólares o Zelle.');
            
            if (teniaDescuento && window.subtotalSinDescuento > 0) {
                actualizarTotales(window.subtotalSinDescuento);
            }
        }
    }

    // ==========================================================
    // 8. CLIENTE Y CRÉDITO
    // ==========================================================
    $('#id_cliente').on('change', function() {
        let limite = $('option:selected', this).data('limite') || 0;
        let deuda = $('option:selected', this).data('deuda') || 0;

        $('#cliente_limite').text(parseFloat(limite).toFixed(2));

        if (deuda > 0) {
            $('#cliente_deuda').text(parseFloat(deuda).toFixed(2));
            $('#cliente_deuda_container').show();
        } else {
            $('#cliente_deuda_container').hide();
        }
        $('#info_cliente').show();

        actualizarCalculoPagos();
    });

    // ==========================================================
    // 9. REFERENCIAS DE PAGO (Zelle / Pago Móvil)
    // ==========================================================
    window.solicitarReferencia = function(metodo) {
        const mapeo = {
            'pago_pagomovil_bs': { 
                t: 'Referencia Pago Móvil', id: 'referencia_pagomovil',
                btnClass: 'btn-info', icon: 'fa-university'
            },
            'pago_zelle_usd': { 
                t: 'Confirmación Zelle', id: 'referencia_zelle',
                btnClass: 'btn-warning', icon: 'fa-key'
            }
        };

        if (!mapeo[metodo]) return;

        if ($(`#${mapeo[metodo].id}`).length === 0) {
            $('#venta-form').append(`<input type="hidden" name="${mapeo[metodo].id}" id="${mapeo[metodo].id}">`);
        }

        let valorActual = $(`#${mapeo[metodo].id}`).val();

        Swal.fire({
            title: mapeo[metodo].t,
            input: 'text',
            inputLabel: 'Ingrese el número de comprobante',
            inputPlaceholder: 'Ej: 123456',
            inputValue: valorActual,
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#6c757d',
            heightAuto: false,
            inputAttributes: { autocapitalize: 'off', autocorrect: 'off', autocomplete: 'off' }
        }).then((result) => {
            if (result.isConfirmed) {
                $(`#${mapeo[metodo].id}`).val(result.value);
                let $input = $(`input[name="${metodo}"]`);
                let $boton = $input.closest('.input-group').find('button');
                
                if (result.value.trim() !== "") {
                    $input.addClass('is-valid');
                    $boton.removeClass('btn-warning btn-primary btn-info').addClass('btn-success').html('<i class="fa fa-check"></i>');
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Referencia guardada', showConfirmButton: false, timer: 1500 });
                } else {
                    $input.removeClass('is-valid');
                    $boton.removeClass('btn-success').addClass(mapeo[metodo].btnClass).html(`<i class="fa ${mapeo[metodo].icon}"></i>`);
                }
            }
        });
    };

    // ==========================================================
    // 10. TOGGLE PRESUPUESTO
    // ==========================================================
    $('#switchPresupuesto').on('change', function() {
        const $form = $('#venta-form');
        const $btn = $('#btn-finalizar');
        const $paneles = $('.panel-bloqueable');
        let totalUSD = parseFloat($('#total_hidden').val()) || 0;

        if ($(this).is(':checked')) {
            $form.attr('action', "{{ route('ventas.presupuesto') }}").attr('target', '_blank');
            $btn.attr('class', 'btn btn-warning btn-block btn-lg mt-3 shadow font-weight-bold text-dark')
                .html('<i class="fa fa-file-pdf-o"></i> GENERAR PRESUPUESTO');
            $btn.prop('disabled', detalleVentas.length === 0);
            
            $paneles.css({ 'opacity': '0.3', 'pointer-events': 'none' });
            $paneles.find('input, select, button').prop('disabled', true);
            
            if ($('#switchCredito').is(':checked')) {
                $('#switchCredito').prop('checked', false).trigger('change');
            }
        } else {
            $form.attr('action', "{{ route('ventas.store') }}").removeAttr('target');
            $btn.attr('class', 'btn btn-success btn-block btn-lg mt-3 shadow')
                .html('<i class="fa fa-check-circle"></i> FINALIZAR VENTA');
            
            $paneles.css({ 'opacity': '1', 'pointer-events': 'auto' });
            const ofertaGlobalActiva = {{ $ofertasActivas ? 'true' : 'false' }};
            $paneles.find('input, select, button').each(function() {
                if (this.id === 'porcentaje_descuento' && !ofertaGlobalActiva) return;
                $(this).prop('disabled', false);
            });
            actualizarCalculoPagos();
        }
    });

    // ==========================================================
    // 11. TOGGLE CRÉDITO
    // ==========================================================
    $('#switchCredito').on('change', function() {
        let checkbox = $(this);
        
        if (checkbox.is(':checked')) {
            @cannot('gestionar-creditos-avanzado')
                checkbox.prop('checked', false);
                Swal.fire({
                    title: '¿Solicitar Autorización?',
                    text: "Se enviará un PIN de 6 dígitos al WhatsApp del jefe para habilitar este crédito.",
                    icon: 'warning', showCancelButton: true,
                    confirmButtonText: 'Sí, enviar PIN', cancelButtonText: 'Cancelar', allowOutsideClick: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.post("{{ route('ventas.solicitar_pin') }}", {
                            _token: "{{ csrf_token() }}",
                            local_nombre: "{{ $local->nombre }}",
                            cliente_nombre: $('#id_cliente option:selected').text().trim(),
                            monto_total: $('#total_hidden').val(),
                            cantidad_items: detalleVentas.length
                        }, function(response) {
                            if(response.wa_link) window.open(response.wa_link, '_blank');
                            
                            Swal.fire({
                                title: 'Introduce el PIN', text: 'El jefe recibió un código de 6 dígitos',
                                input: 'text', inputAttributes: { maxlength: 6, autocapitalize: 'off' },
                                showCancelButton: true, confirmButtonText: 'Validar PIN', cancelButtonText: 'Cancelar',
                                showLoaderOnConfirm: true, allowOutsideClick: false,
                                preConfirm: (pin) => {
                                    return $.post("{{ route('ventas.verificar_pin') }}", {
                                        _token: "{{ csrf_token() }}", pin: pin
                                    }).done(() => {
                                        $('#pin_autorizacion').val(pin);
                                    }).fail(error => {
                                        Swal.showValidationMessage(error.responseJSON.message);
                                    });
                                }
                            }).then((res) => {
                                if (res.isConfirmed) {
                                    checkbox.prop('checked', true);
                                    $('#seccion_credito').fadeIn();
                                    actualizarCalculoPagos();
                                    Swal.fire('Autorizado', 'Crédito desbloqueado.', 'success');
                                } else {
                                    $('#seccion_credito').hide();
                                    checkbox.prop('checked', false);
                                    $('#pin_autorizacion').val('');
                                    actualizarCalculoPagos();
                                }
                            });
                        });
                    } else {
                        $('#seccion_credito').hide();
                        checkbox.prop('checked', false);
                        actualizarCalculoPagos();
                    }
                });
            @else
                $('#seccion_credito').fadeIn();
                actualizarCalculoPagos();
            @endcannot
        } else {
            $('#pin_autorizacion').val('');
            $('#seccion_credito').fadeOut();
            actualizarCalculoPagos();
        }
    });

    // ==========================================================
    // 12. SUBMIT DEL FORMULARIO
    // ==========================================================
    $(document).on('change', 'input[name="tipo_documento"]', function() {
        if ($('#tipo_documento_real').length === 0) {
            $('#venta-form').append('<input type="hidden" name="tipo_documento" id="tipo_documento_real">');
        }
        $('#tipo_documento_real').val($(this).val());
        $('input[name="tipo_documento"]').closest('label').removeClass('active');
        $(this).closest('label').addClass('active');
    });

    $('#venta-form').on('submit', function(e) {
        if ($('#switchPresupuesto').is(':checked')) {
            $(this).attr('action', '{{ route("ventas.presupuesto") }}').attr('target', '_blank');
            setTimeout(() => {
                $('#btn-finalizar').prop('disabled', false).html('<i class="fa fa-file-pdf-o"></i> GENERAR PRESUPUESTO');
            }, 1200);
            return true;
        }

        $(this).attr('action', '{{ route("ventas.store") }}').removeAttr('target');
        e.preventDefault();
        e.stopImmediatePropagation();

        if (!detalleVentas || detalleVentas.length === 0) {
            Swal.fire('Carrito Vacío', 'Debes agregar al menos un producto.', 'error');
            return false;
        }

        // Validar referencias si hay montos
        if ((parseFloat($('input[name="pago_zelle_usd"]').val())||0) > 0 && !$('#referencia_zelle').val()) {
            Swal.fire('Referencia faltante', 'Ingrese la referencia de Zelle.', 'warning'); return false;
        }
        if ((parseFloat($('input[name="pago_pagomovil_bs"]').val())||0) > 0 && !$('#referencia_pagomovil').val()) {
            Swal.fire('Referencia faltante', 'Ingrese la referencia del Pago Móvil.', 'warning'); return false;
        }

        // Cargar datos al modal de confirmación
        $('#confirm_total_usd').text($('#total_final_usd').text());
        $('#confirm_total_bs').text($('#total_final_bs').text());
        $('#confirm_p_usd').text($('input[name="pago_usd_efectivo"]').val() || '0.00');
        $('#confirm_p_bs_efec').text($('input[name="pago_bs_efectivo"]').val() || '0.00');
        $('#confirm_p_zelle').text($('input[name="pago_zelle_usd"]').val() || '0.00');
        $('#confirm_p_punto').text($('input[name="pago_punto_bs"]').val() || '0.00');
        $('#confirm_p_pm').text($('input[name="pago_pagomovil_bs"]').val() || '0.00');

        let montoDesc = parseFloat($('#descuento_usd_hidden').val()) || 0;
        if (montoDesc > 0) {
            $('#confirm_seccion_descuento').show();
            $('#confirm_antes_usd').text('$ ' + window.subtotalSinDescuento.toFixed(2));
            $('#confirm_porcentaje').text($('#porcentaje_descuento').val());
            $('#confirm_descuento_usd').text('$ ' + montoDesc.toFixed(2));
        } else {
            $('#confirm_seccion_descuento').hide();
        }

        // IVA
        let totalBs = parseFloat($('#total_bs_hidden').val()) || 0;
        let baseImponible = totalBs / 1.16;
        let iva = baseImponible * 0.16;
        $('#confirm_base_imponible_bs').text(baseImponible.toFixed(2));
        $('#confirm_iva_bs').text(iva.toFixed(2));

        // Abono
        let excedente = parseFloat($('#display_excedente_usd').text().replace(/[^0-9.]/g, '')) || 0;
        if ($('#pago_excedente_abono').is(':checked') && excedente > 0) {
            $('#fila_confirm_abono').show();
            $('#confirm_monto_abono').text('$ ' + excedente.toFixed(2));
        } else {
            $('#fila_confirm_abono').hide();
        }

        // Crédito
        let montoCred = parseFloat($('#monto_credito_usd').val()) || 0;
        if (montoCred > 0) {
            $('#fila_confirm_credito').show();
            $('#confirm_monto_credito').text('$ ' + montoCred.toFixed(2));
        } else {
            $('#fila_confirm_credito').hide();
        }

        $('#modalConfirmarVenta').modal('show');
    });

    $(document).on('click', '#btnProcesarVentaFinal', function() {
        let correlativo = $('#correlativo_nota').val() || '';
        if ($('#venta-form input[name="correlativo_nota"]').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="correlativo_nota" value="${correlativo}">`);
        } else {
            $('#venta-form input[name="correlativo_nota"]').val(correlativo);
        }
        
        let tipoDoc = $('input[name="tipo_documento"]:checked').val() || 'nota_entrega';
        if ($('#tipo_documento_real').length === 0) {
            $('#venta-form').append(`<input type="hidden" name="tipo_documento" id="tipo_documento_real" value="${tipoDoc}">`);
        } else {
            $('#tipo_documento_real').val(tipoDoc);
        }

        $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Procesando...');
        $('#btn-finalizar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Procesando...');
        document.getElementById('venta-form').submit();
    });

    // Verificar si la cédula ya existe al salir del campo
    $('input[name="identificacion"]').on('blur', function() {
        let cedula = $(this).val().trim();
        if (!cedula || cedula === 'V-') return;

        $.get("{{ route('clientes.verificarCedula') }}", { identificacion: cedula }, function(res) {
            if (res.existe) {
                Swal.fire({
                    title: 'Cliente ya registrado',
                    html: 'Ya existe un cliente con esta cédula:<br><strong>' + res.cliente.nombre + ' (' + res.cliente.identificacion + ')</strong>',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Usar este cliente',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Seleccionar (o crear) la opción en el select de clientes del POS
                        let $select = $('#id_cliente');
                        let $opt = $select.find('option[value="' + res.cliente.id + '"]');
                        if ($opt.length === 0) {
                            $opt = new Option(
                                res.cliente.nombre + ' (' + res.cliente.identificacion + ')',
                                res.cliente.id, true, true
                            );
                            $select.append($opt);
                        } else {
                            $select.val(res.cliente.id);
                        }
                        $($opt).attr('data-limite', res.cliente.limite_credito)
                               .attr('data-deuda', res.cliente.saldo_pendiente);
                        $select.trigger('change');
                        $('#modalClienteRapido').modal('hide');
                        $('#formClienteRapido')[0].reset();
                    }
                });
            }
        });
    });
    
    // ==========================================================
    // 13. CLIENTE RÁPIDO (Modal)
    // ==========================================================
    $('#formClienteRapido').on('submit', function(e) {
        e.preventDefault();

        let $form = $(this); // ← CAPTURA el formulario AQUÍ
        let cedula = $('input[name="identificacion"]').val().trim();

        // Verificación previa: si la cédula ya existe, ofrecer usar el cliente existente
        $.get("{{ route('clientes.verificarCedula') }}", { identificacion: cedula }, function(res) {
            if (res.existe) {
                Swal.fire({
                    title: 'Cliente ya registrado',
                    html: 'Ya existe un cliente con esta cédula:<br><strong>' + res.cliente.nombre + ' (' + res.cliente.identificacion + ')</strong>',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Usar este cliente',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        let $select = $('#id_cliente');
                        let $opt = $select.find('option[value="' + res.cliente.id + '"]');
                        if ($opt.length === 0) {
                            $opt = new Option(
                                res.cliente.nombre + ' (' + res.cliente.identificacion + ')',
                                res.cliente.id, true, true
                            );
                            $select.append($opt);
                        } else {
                            $select.val(res.cliente.id);
                        }
                        $($opt).attr('data-limite', res.cliente.limite_credito)
                               .attr('data-deuda', res.cliente.saldo_pendiente);
                        $select.trigger('change');
                        $('#modalClienteRapido').modal('hide');
                        $('#formClienteRapido')[0].reset();
                    }
                });
                return; // No continúa con la creación
            }

            // Si no existe, continúa con el flujo normal de creación
            let btn = $('#btnGuardarCliente');
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Guardando...');

            $.ajax({
                url: "{{ route('clientes.store_ajax') }}",
                method: "POST",
                data: $form.serialize(), // ← USA $form, no $(this)
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                success: function(response) {
                    if (response.success) {
                        let newOption = new Option(
                            `${response.cliente.nombre} (${response.cliente.identificacion})`, 
                            response.cliente.id, true, true
                        );
                        $(newOption).attr('data-limite', response.cliente.limite_credito).attr('data-deuda', 0);
                        $('#id_cliente').append(newOption).trigger('change');
                        $('#modalClienteRapido').modal('hide');
                        $('#formClienteRapido')[0].reset();
                        Swal.fire('¡Éxito!', 'Cliente registrado y seleccionado.', 'success');
                    }
                },
                error: function(xhr) {
                    let msgs = [];
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        Object.values(xhr.responseJSON.errors).forEach(arr => msgs.push(...arr));
                        Swal.fire('Errores de validación', msgs.join('<br>'), 'error');
                    } else {
                        Swal.fire('Error: No está Autorizado para esta acción' || 'Error al registrar cliente.', 'error');
                    }
                },
                complete: () => btn.prop('disabled', false).html('<i class="fa fa-save"></i> Guardar Cliente')
            });
        });
    });

    // ==========================================================
    // 14. VALIDACIÓN IDENTIFICACIÓN (Modal Cliente)
    // ==========================================================
    (function() {
        const $input = $('input[name="identificacion"]');
        let inicial = ($input.val() || '').replace(/\D/g, '').substring(0, 9);
        if (inicial.length > 0) $input.val('V-' + inicial);

        $input.on('input', function() {
            let numeros = $(this).val().replace(/\D/g, '').substring(0, 9);
            $(this).val(numeros.length > 0 ? 'V-' + numeros : 'V-');
        }).on('keydown click focus select', function() {
            if (this.selectionStart < 2) this.setSelectionRange(2, 2);
        }).on('keydown', function(e) {
            if ((e.key === 'Backspace' || e.key === 'Delete') && this.selectionStart <= 2 && this.selectionEnd <= 2) {
                e.preventDefault();
            }
        });
    })();

    // ==========================================================
    // 15. IMPRESIÓN POST-VENTA
    // ==========================================================
    @if(session('imprimir_documento'))
    $(function() {
        const docData = @json(session('imprimir_documento'));
        $('#modal_titulo_doc').text(docData.tipo + ' Generada:');
        $('#modal_codigo_doc').text(docData.codigo);
        const urlShow = "{{ url('ventas') }}/" + docData.venta_id;
        $('#btn_confirmar_impresion').attr('href', urlShow).attr('target', '_blank');
        $('#modalImprimirDocumento').modal('show');
        $('#btn_confirmar_impresion').on('click', function() {
            setTimeout(() => $('#modalImprimirDocumento').modal('hide'), 1000);
        });
    });
    @endif

    
});
</script>
@endsection