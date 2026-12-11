<div class="modal fade" id="modalCreditoDirectoGeneral" tabindex="-1" role="dialog" aria-labelledby="modalCreditoDirectoGeneralLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalCreditoDirectoGeneralLabel">
                    <i class="fa fa-plus-circle"></i> Registrar Nuevo Crédito Directo
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            
            <form action="{{ route('creditos.directo.store_general') }}" method="POST" id="formCreditoDirectoGeneral">
                @csrf
                <input type="hidden" name="pin_autorizacion" id="pin_autorizacion_directo_general">

                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-12 form-group">
                            <label for="cliente_id_general" class="font-weight-bold">Seleccionar Cliente <span class="text-danger">*</span></label>
                            <select name="cliente_id" id="cliente_id_general" class="form-control select2-modal" required>
                                <option value="">-- Seleccione un cliente --</option>
                                @foreach($todosLosClientes as $cli)
                                    <option value="{{ $cli->id }}">
                                        {{ $cli->nombre }} ({{ $cli->identificacion }}){{ $cli->credito_bloqueado ? ' 🔒 BLOQUEADO' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Panel de información financiera del cliente seleccionado --}}
                        <div class="col-md-12">
                            <div id="info_cliente_general" class="alert alert-secondary mb-3" style="display:none;">
                                <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:8px;">
                                    <div>
                                        <div class="font-weight-bold" id="info_cliente_nombre_general">--</div>
                                        <small class="text-muted" id="info_cliente_ident_general">--</small>
                                    </div>
                                    <div class="text-right">
                                        <div><small class="text-muted">Límite global:</small> <span class="font-weight-bold" id="info_cliente_limite_general">$0.00</span></div>
                                        <div><small class="text-muted">Deuda global:</small> <span class="font-weight-bold text-danger" id="info_cliente_deuda_general">$0.00</span></div>
                                        <div><small class="text-muted">Saldo a favor:</small> <span class="font-weight-bold text-info" id="info_cliente_favor_general">$0.00</span></div>
                                        <div><small class="text-muted">Disponible:</small> <span class="font-weight-bold text-success" id="info_cliente_disponible_general">$0.00</span></div>
                                    </div>
                                </div>
                                <div id="info_cliente_bloqueo_general" class="alert alert-danger mt-2 mb-0" style="display:none;">
                                    <i class="fas fa-lock"></i>
                                    <strong>Crédito bloqueado.</strong>
                                    <span id="info_cliente_motivo_bloqueo_general"></span>
                                </div>
                            </div>
                        </div>
                        {{-- NUEVO CAMPO: SELECTOR DE LOCAL PARA ADMIN --}}
                        @if(auth()->user()->esAdmin())
                        <div class="col-md-12 form-group">
                            <label class="font-weight-bold">Local (Caja a afectar) <span class="text-danger">*</span></label>
                            <select name="id_local" class="form-control" required>
                                <option value="">-- Seleccione un local --</option>
                                @foreach($locales as $local)
                                    <option value="{{ $local->id }}">{{ $local->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        <div class="col-md-6 form-group">
                            <label for="monto_credito_usd_general" class="font-weight-bold">Monto del Crédito ($) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><i class="fa fa-dollar"></i></span>
                                </div>
                                <input type="number" step="0.01" min="0.01" name="monto_credito_usd" id="monto_credito_usd_general" class="form-control form-control-lg font-weight-bold text-danger" placeholder="0.00" required>
                            </div>
                        </div>

                        <div class="col-md-6 form-group">
                            <label for="fecha_credito_general" class="font-weight-bold">Fecha del Registro <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="fecha_credito" id="fecha_credito_general" class="form-control" value="{{ date('Y-m-d\TH:i') }}" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="observacion_general" class="font-weight-bold">Detalle / Concepto del Crédito</label>
                        <textarea name="observacion" id="observacion_general" class="form-control" rows="3" placeholder="Ej: Crédito otorgado de forma directa sin venta en caja. Nota de entrega, etc."></textarea>
                    </div>

                    {{-- Validación de PIN si el usuario no posee permisos avanzados --}}
                    @cannot('gestionar-creditos-avanzado')
                        <div class="alert alert-warning border-warning d-flex justify-content-between align-items-center mb-0 mt-3" id="bloque_pin_warning_general">
                            <div>
                                <i class="fa fa-lock fa-lg text-warning mr-2"></i>
                                <span class="font-weight-bold" id="estado_pin_texto_general">Requiere autorización de supervisor</span>
                            </div>
                            <button type="button" class="btn btn-warning btn-sm font-weight-bold" id="btnSolicitarPinDirectoGeneral">
                                <i class="fa fa-key"></i> Solicitar / Validar PIN
                            </button>
                        </div>
                    @endcannot
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fa fa-times"></i> Cancelar
                    </button>
                    <button type="submit" class="btn btn-success font-weight-bold" id="btnGuardarCreditoDirectoGeneral">
                        <i class="fa fa-check"></i> Guardar Crédito Directo
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>