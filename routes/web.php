<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InsumosController;
use App\Http\Controllers\IncidenciasController;
use App\Http\Controllers\LocalController;
use App\Http\Controllers\ReportesController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\ModeloVentaController;
use App\Http\Controllers\DespachoController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CreditoController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\VentaController;
use App\Models\AutorizacionPin;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\EntradaController;
use App\Http\Controllers\ConfigOfertaController;
use App\Http\Controllers\MovimientoCajaController;
use App\Http\Controllers\InsumosMayoresController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\CorrelativoController;
use App\Http\Controllers\PromocionReglaController;
use App\Http\Controllers\AuditoriaSistemaController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LandingCarouselController;

Route::get('/portal', [LandingController::class, 'index'])->name('landing');
Route::get('/catalogo', [LandingController::class, 'catalogo'])->name('landing.catalogo');
Route::get('/producto/{insumo}', [LandingController::class, 'show'])->name('landing.producto');
/*
|-------------------------------------------------------------------------- 
| Web Routes
|-------------------------------------------------------------------------- 
*/

Route::get('/', function () {
    return redirect()->route('home');
});

Auth::routes();

Route::get('/registro-cliente', [ClienteController::class, 'create'])->name('clientes.create');
Route::post('/registro-cliente', [ClienteController::class, 'store'])->name('clientes.store');

Route::middleware(['auth'])->group(function () {
    Route::prefix('config-ofertas')->group(function () {
        Route::get('/', [ConfigOfertaController::class, 'index'])->name('config-ofertas.index');
        Route::post('/store', [ConfigOfertaController::class, 'store'])->name('config-ofertas.store');
        Route::patch('/{id}/desactivar', [ConfigOfertaController::class, 'desactivar'])->name('config-ofertas.desactivar');
    });

    //CARRUSEL
    Route::prefix('admin/landing')->middleware('admin')->group(function () {
    Route::get('/carrusel', [LandingCarouselController::class, 'index'])->name('landing.carrusel.index');
    Route::get('/carrusel/buscar', [LandingCarouselController::class, 'buscar'])->name('landing.carrusel.buscar');
    Route::get('/carrusel/insumo/{insumo}', [LandingCarouselController::class, 'insumo'])->name('landing.carrusel.insumo');
    Route::post('/carrusel', [LandingCarouselController::class, 'store'])->name('landing.carrusel.store');
    Route::delete('/carrusel/{slide}', [LandingCarouselController::class, 'destroy'])->name('landing.carrusel.destroy');
    Route::patch('/carrusel/{slide}/toggle', [LandingCarouselController::class, 'toggle'])->name('landing.carrusel.toggle');
    Route::post('/carrusel/reordenar', [LandingCarouselController::class, 'reordenar'])->name('landing.carrusel.reordenar');
    });
    Route::get('/debug-bcv', function () {
        try {
            $rate = app(\App\Services\BcvRateService::class)->getCurrentRate('USD');
            dd($rate);
        } catch (\Throwable $e) {
            dd($e->getMessage());
        }
    });
    Route::get('/pines-activos-ajax', [HomeController::class, 'getPinesAjax'])->name('admin.pines_activos');

    // Rutas de Usuarios y Perfil Personal
    Route::get('/perfil', [PerfilController::class, 'edit'])->name('perfil.edit');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::get('/usuarios', [UserController::class, 'index'])->name('usuarios.index');
    Route::get('/usuarios/crear', [UserController::class, 'create'])->name('usuarios.create');
    Route::post('/usuarios/guardar', [UserController::class, 'store'])->name('usuarios.store');
    Route::get('/usuarios/{id}/editar', [UserController::class, 'edit'])->name('usuarios.edit');
    Route::put('/usuarios/{id}/actualizar', [UserController::class, 'update'])->name('usuarios.update');
    Route::delete('/usuarios/{id}/eliminar', [UserController::class, 'destroy'])->name('usuarios.destroy');
    Route::get('/usuarios/{id}/show', [UserController::class, 'show'])->name('usuarios.show');

    Route::get('/home', [HomeController::class, 'index'])->name('home');

    // 1. Rutas específicas y de utilidad para Insumos
    Route::prefix('inventario/insumos')->group(function () {
        Route::get('data', [InsumosController::class, 'getInsumosData'])->name('insumos.data');
        Route::get('precios', [InsumosController::class, 'precios'])->name('insumos.precios');
        Route::post('actualizar-costo', [InsumosController::class, 'actualizarCosto'])->name('insumos.actualizarCosto');
        Route::post('{id}/ajuste-precio', [InsumosController::class, 'guardarAjuste'])->whereNumber('id')->name('insumos.ajuste.store');
        Route::delete('{id}/ajuste-precio', [InsumosController::class, 'quitarAjuste'])->whereNumber('id')->name('insumos.ajuste.destroy');
        Route::post('destroy-manual', [InsumosController::class, 'destroy'])->name('insumos.destroy_manual');
        Route::get('/local/{id}', [InsumosController::class, 'listarPorLocal'])->name('inventario.local');
        Route::get('/verificar-descripcion', [InsumosController::class, 'verificarDescripcion'])->name('insumos.verificar_descripcion');

        Route::post('cambiar-estado', [InsumosController::class, 'cambiarEstadoInsumo'])->name('insumo.cambiarEstado');
        Route::get('{id}/barcode-pdf', [InsumosController::class, 'generarCodigoBarrasPdf'])->name('insumos.barcode_pdf');

        // Vista del Carrito de Etiquetas
        Route::get('etiquetas', [InsumosController::class, 'etiquetasView'])->name('insumos.etiquetas');
        // Búsqueda AJAX para el autocompletado del buscador
        Route::get('buscar-ajax', [InsumosController::class, 'buscarInsumosAjax'])->name('insumos.buscar_ajax');
        // Generación del PDF Múltiple
        Route::post('barcode-pdf-multiple', [InsumosController::class, 'generarCodigosBarrasPdfMultiple'])->name('insumos.barcode_pdf_multiple');

        // Rutas para los albumes de fotos
        Route::get('/{id}/album', [InsumosController::class, 'albumIndex'])->name('insumos.album');
        Route::post('/{id}/album/multiple', [InsumosController::class, 'albumStoreMultiple'])->name('insumos.album.store_multiple');
        Route::put('/album/foto/{fotoId}', [InsumosController::class, 'albumUpdateFoto'])->name('insumos.album.update_foto');
        Route::delete('/album/foto/{fotoId}', [InsumosController::class, 'albumDestroyFoto'])->name('insumos.album.destroy_foto');
        Route::post('/album/foto/{fotoId}/principal', [InsumosController::class, 'albumSetPrincipal'])->name('insumos.album.set_principal');
        Route::get('album-general', [InsumosController::class, 'albumGeneral'])->name('insumos.album.general');

        // Historial de vida de insumo (Timeline)
        Route::get('/insumos/historial-vida', [InsumosController::class, 'historialVidaIndex'])->name('insumos.historial_vida.index');
        Route::get('/insumos/historial-vida/data/{id}', [InsumosController::class, 'getHistorialVidaData'])->name('insumos.historial_vida.data');
    });

    // 3. Resource estándar de Insumos
    Route::post('insumos/importar-oferta', [InsumosController::class, 'importar'])->name('insumos.importar');
    Route::post('/insumos/store-rapido', [InsumosController::class, 'storeRapido'])->name('insumos.store_rapido');
    Route::resource('insumos', InsumosController::class);

    // Grupo de rutas para Despachos
    Route::group(['prefix' => 'despacho'], function () {
        // --- RUTAS DE Vistas y Acciones Generales ---
        Route::get('/', [DespachoController::class, 'index'])->name('despacho.index');
        Route::get('/create', [DespachoController::class, 'create'])->name('despacho.create');
        Route::post('/store', [DespachoController::class, 'store'])->name('despacho.store');
        Route::get('/data', [DespachoController::class, 'getDespachosData'])->name('despacho.data');
        Route::get('/insumos/{idInsumo}/otros-locales', [DespachoController::class, 'getStockOtrosLocales'])->name('despacho.otrosLocales');

        // --- RUTAS PARA SOLICITUDES (ESTADO PENDIENTE) ---
        Route::get('/solicitud/crear', [DespachoController::class, 'createSolicitud'])->name('despacho.solicitud.create');
        Route::post('/solicitud/guardar', [DespachoController::class, 'storeSolicitud'])->name('despacho.solicitud.store');
        Route::get('/{id}/print', [DespachoController::class, 'printComprobante'])->name('despacho.print');
        // ➔ Nuevas rutas para Editar y Actualizar Solicitudes Pendientes
        Route::get('/solicitud/{id}/edit', [DespachoController::class, 'editSolicitud'])->name('despacho.solicitud.edit');
        Route::put('/solicitud/{id}', [DespachoController::class, 'updateSolicitud'])->name('despacho.solicitud.update');
        Route::delete('/solicitud/{id}', [DespachoController::class, 'destroySolicitud'])->name('despacho.solicitud.destroy');
        Route::get('/insumos-por-local/{idLocal}', [DespachoController::class, 'getInsumosPorLocal'])->name('despacho.insumosPorLocal');
        // --- ACCIÓN DE PROCESAR ENVÍO ---
        Route::post('/{id}/procesar-envio', [DespachoController::class, 'procesarEnvioPendiente'])->name('despacho.procesarEnvio');

        // --- RUTAS ESPECÍFICAS Y GENÉRICAS CON ID ---
        Route::get('/{id}/json', [DespachoController::class, 'getJson'])->name('despacho.json');
        Route::get('/{id}/edit', [DespachoController::class, 'edit'])->name('despacho.edit'); // Despachos En Tránsito
        Route::put('/{id}', [DespachoController::class, 'update'])->name('despacho.update'); 
        Route::get('/{id}', [DespachoController::class, 'show'])->name('despacho.show');
        
        Route::post('/confirmar/{id}', [DespachoController::class, 'confirmarRecepcion'])->name('despacho.confirmar');
        Route::post('/anular/{id}', [DespachoController::class, 'anular'])->name('despacho.anular');
        Route::delete('/{id}', [DespachoController::class, 'destroy'])->name('despacho.destroy');
    });
    

    // --- SECCIÓN DE INCIDENCIAS ---
    Route::get('/incidencias/historial', [IncidenciasController::class, 'historial'])->name('incidencias.historial');
    Route::get('/incidencias/{id_incidencia}/detalles_historial', [IncidenciasController::class, 'detalles_historial'])->name('incidencias.historial_detalles');
    Route::post('/incidencias/deshacer', [IncidenciasController::class, 'deshacer_incidencia'])->name('deshacer_incidencia');
    Route::resource('incidencias', IncidenciasController::class);

        
    Route::post('local/cambiar_status', [LocalController::class, 'cambiar_estado'])->name('local.cambiar_estado');
    Route::resource('local', LocalController::class);
    Route::get('/locales/{id}/vendedores', [CajaController::class, 'getVendedoresPorLocal'])->name('locales.vendedores');
    Route::resource('categorias', CategoriaController::class);
    Route::resource('modelos-venta', ModeloVentaController::class);
    Route::get('api/modelo-datos/{id}', [ModeloVentaController::class, 'getDatos']);

    // --- MÓDULO DE CLIENTES ---
    Route::post('/clientes-ajax', [ClienteController::class, 'storeAjax'])->name('clientes.store_ajax');
    Route::post('clientes/store-rapido', [ClienteController::class, 'storeRapido'])->name('clientes.storeRapido');
    Route::get('clientes/verificar-cedula', [ClienteController::class, 'verificarCedula'])
        ->name('clientes.verificarCedula');
    Route::get('clientes/pendientes', [ClienteController::class, 'listaActivar'])->name('clientes.pendientes');
    Route::patch('clientes/{id}/activar', [ClienteController::class, 'activar'])->name('clientes.activar');

    Route::resource('clientes', ClienteController::class)->except(['create', 'store']);

    // --- GESTIÓN DE CAJA ---
    Route::get('/cajas/seleccionar', [CajaController::class, 'seleccionar'])->name('cajas.seleccionar');
    Route::post('/cajas/seleccionar', [CajaController::class, 'entrarCaja'])->name('cajas.entrar');
    Route::resource('cajas', CajaController::class)->only(['create', 'store', 'edit', 'update']);
    Route::get('cajas/historial', [CajaController::class, 'index'])->name('cajas.index'); 
    
    Route::middleware(['auth'])->prefix('movimientos-caja')->group(function () {
        Route::get('/', [MovimientoCajaController::class, 'index'])->name('movimientos.index');
        Route::get('/create', [MovimientoCajaController::class, 'create'])->name('movimientos.create');
        Route::post('/store', [MovimientoCajaController::class, 'store'])->name('movimientos.store');
        Route::put('/{id}/update', [MovimientoCajaController::class, 'update'])->name('movimientos.update');
        Route::delete('/{id}/destroy', [MovimientoCajaController::class, 'destroy'])->name('movimientos.destroy');
    });

    Route::post('cajas/anular/{id}', [CajaController::class, 'anular'])
        ->name('cajas.anular')
        ->middleware('can:auditar-cajas'); 

    // --- MÓDULO DE VENTAS (Protegido por Caja Abierta) ---
    Route::middleware(['caja.abierta'])->group(function () {
        Route::get('ventas/{id}/ticket', [VentaController::class, 'imprimirTicket'])->name('ventas.ticket');
        Route::get('api/insumos/{id}/precio', [VentaController::class, 'getPrecioInsumo']);
        Route::post('/ventas/solicitar-pin', [VentaController::class, 'solicitarPin'])->name('ventas.solicitar_pin');
        Route::post('/ventas/verificar-pin', [VentaController::class, 'verificarPin'])->name('ventas.verificar_pin');
        Route::post('/ventas/presupuesto', [VentaController::class, 'generarPresupuesto'])->name('ventas.presupuesto');
        Route::post('ventas/{id}/anular', [VentaController::class, 'anular'])->name('ventas.anular');
        Route::get('ventas/buscar-insumos', [VentaController::class, 'buscarInsumos'])->name('ventas.buscar_insumos');
        Route::resource('ventas', VentaController::class);
        Route::get('/ventas/proximo-correlativo-nota', [VentaController::class, 'getProximoCorrelativo'])->name('ventas.correlativo');
    });

  // --- MÓDULO DE CRÉDITOS ---
  Route::prefix('creditos')->group(function () {
      Route::get('/', [CreditoController::class, 'index'])->name('creditos.index');
      Route::get('/cobranza-alertas', [CreditoController::class, 'cobranzaAlertas'])->name('creditos.cobranza_alertas');
      Route::post('/directo-general', [CreditoController::class, 'storeDirectoGeneral'])->name('creditos.directo.store_general');
      
      // 1. Rutas GET específicas (Deben ir ANTES de /{id})
      Route::get('/{id}/modal-interes', [CreditoController::class, 'modalInteres'])->name('creditos.modalInteres');
      Route::get('/{id}/historial-fechas', [CreditoController::class, 'historialPorFecha'])->name('creditos.historial_crediticio');
      Route::get('/{id}/historial', [CreditoController::class, 'historial'])->name('creditos.historial');
      Route::get('/{id}/productos', [CreditoController::class, 'listarProductos'])->name('creditos.productos');
      Route::get('/pdf-estado-cuenta/{cliente_id}', [CreditoController::class, 'pdfEstadoCuenta'])->name('creditos.pdf_estado_cuenta');
      Route::get('/pdf-notificacion/{cliente_id}', [CreditoController::class, 'pdfNotificacionCobranza'])->name('creditos.pdf_notificacion');
      // 2. Rutas POST
      Route::get('/abonos/{id}/editar', [CreditoController::class, 'editAbono'])->name('abonos.edit');
      Route::put('/abonos/{id}', [CreditoController::class, 'updateAbono'])->name('abonos.update');
      Route::post('/{id}/abono', [CreditoController::class, 'registrarAbono'])->name('creditos.abono');
      Route::post('/{id}/revalorizar', [CreditoController::class, 'revalorizar'])->name('creditos.revalorizar');
      Route::post('/abono/{id}/anular', [CreditoController::class, 'anularAbono'])->name('abonos.anular');
      Route::post('/{id}/aplicar-interes', [CreditoController::class, 'aplicarInteres'])->name('creditos.aplicarInteres');
      Route::post('/interes/{id}/anular', [CreditoController::class, 'anularInteres'])
          ->name('creditos.interes.anular')
          ->middleware('can:anular-interes');
      Route::post('/cliente/{id_cliente}/procesar-reembolso', [CreditoController::class, 'procesarReembolso'])->name('creditos.procesarReembolso');
      Route::post('/cliente/{id}/directo', [CreditoController::class, 'storeDirecto'])->name('creditos.directo.store');

      Route::post('/cliente/{id}/bloquear', [CreditoController::class, 'bloquearCredito'])
          ->name('creditos.bloquear');
      Route::post('/cliente/{id}/desbloquear', [CreditoController::class, 'desbloquearCredito'])->name('creditos.desbloquear');
      Route::get('/cliente/{cliente}/resumen', [CreditoController::class, 'resumenCliente'])->name('creditos.cliente.resumen');
      // 3. Rutas comodín genéricas (Al final)
      Route::get('/{id}', [CreditoController::class, 'show'])->name('creditos.show');
      Route::delete('/{id}', [CreditoController::class, 'destroy'])->name('creditos.destroy');
  });

  
  
    // --- MÓDULO DE PROVEEDORES ---
    Route::prefix('proveedores')->group(function () {
        Route::get('/', [ProveedorController::class, 'index'])->name('proveedores.index');
        Route::get('/crear', [ProveedorController::class, 'create'])->name('proveedores.create');
        Route::post('/guardar', [ProveedorController::class, 'store'])->name('proveedores.store');
        Route::get('/{id}/editar', [ProveedorController::class, 'edit'])->name('proveedores.edit');
        Route::post('/{id}/actualizar', [ProveedorController::class, 'update'])->name('proveedores.update');
        Route::delete('/{id}/eliminar', [ProveedorController::class, 'destroy'])->name('proveedores.destroy');
    });

    // --- ENTRADAS ---
    Route::prefix('entradas')->group(function () {
        Route::get('/', [EntradaController::class, 'index'])->name('entradas.index');
        Route::get('/data', [EntradaController::class, 'getEntradasData'])->name('entradas.data');
        Route::get('/crear', [EntradaController::class, 'create'])->name('entradas.create');
        Route::post('/guardar', [EntradaController::class, 'store'])->name('entradas.store');
        Route::get('/insumos-json', [EntradaController::class, 'getInsumosJson'])->name('entradas.insumos_json');
        Route::get('/recepcion/data', [EntradaController::class, 'getDataRecepciones'])->name('entradas.recepcion.data');

        // Nueva ruta para la bandeja de pendientes de recepción (Almacén X10)
        Route::get('/recepcion/pendientes', [EntradaController::class, 'pendientesRecepcion'])->name('entradas.recepcion');
        // Nueva ruta para procesar/aprobar un ítem o lote de recepción
        Route::post('/recepcion/{id}/procesar', [EntradaController::class, 'procesarRecepcion'])->name('entradas.procesar');
        // Ruta para revertir una recepción fraccionada y unificar de nuevo
        Route::delete('/recepcion/revertir/{id}', [EntradaController::class, 'revertirRecepcion'])->name('entradas.revertir');

        Route::get('/{id}', [EntradaController::class, 'show'])->name('entradas.show');
        Route::delete('/{id}/anular', [EntradaController::class, 'destroy'])->name('entradas.anular');
    });
    
    Route::get('generar_reporte', [ReportesController::class, 'store'])->name('generar_reporte');
    Route::resource('reportes', ReportesController::class);

    Route::get('graficas', function () {
        return view('graficas.index');
    });

    // --- MAYORISTA ---
    Route::prefix('mayorista')->group(function () {
        Route::get('/', [InsumosMayoresController::class, 'index'])->name('insumos-mayores.index');
        Route::get('/listas', [InsumosMayoresController::class, 'listarOfertas'])->name('insumos-mayores.listas');
        Route::get('/items/{id}', [InsumosMayoresController::class, 'verItems'])->name('insumos-mayores.items');
        Route::post('/pedido/guardar', [InsumosMayoresController::class, 'guardarPedido'])->name('pedidos.store');
        Route::get('/mis-pedidos', [InsumosMayoresController::class, 'misPedidos'])->name('pedidos.mis_pedidos');
        Route::get('/pedido/detalle/{id}', [InsumosMayoresController::class, 'show'])->name('pedidos.show');
        Route::get('/pedido/{id}/editar', [InsumosMayoresController::class, 'editarPedido'])->name('pedidos.editar');
        Route::get('/cargar-oferta', [InsumosMayoresController::class, 'createImport'])->name('insumos-mayores.formulario');
        Route::post('/ofertas/importar', [InsumosMayoresController::class, 'importar'])->name('insumos-mayores.importar');
        Route::put('/pedido/{id}/actualizar', [InsumosMayoresController::class, 'actualizarPedido'])->name('pedidos.actualizar');
        Route::patch('/pedido/{id}/cancelar', [InsumosMayoresController::class, 'cancelarPedidoCliente'])->name('pedidos.cancelar.cliente');
        
        Route::get('/generar-plantilla', [InsumosMayoresController::class, 'plantillaForm'])->name('insumos-mayores.plantilla');
        
        Route::post('/generar-plantilla/exportar', [InsumosMayoresController::class, 'exportarPlantilla'])->name('insumos-mayores.exportar_plantilla');
    });

    // --- GRUPO ADMIN ---
    Route::prefix('admin')->middleware(['admin'])->group(function () {
        Route::patch('/pedido/{id}/cancelar-admin', [InsumosMayoresController::class, 'cancelarPedidoAdmin'])->name('pedidos.cancelar.admin');
        Route::get('/ofertas/gestion', [InsumosMayoresController::class, 'gestionOfertas'])->name('insumos-mayores.gestion');
        Route::get('/ofertas/{id}/editar', [InsumosMayoresController::class, 'editarLista'])->name('insumos-mayores.editar');
        Route::put('/ofertas/{id}/actualizar', [InsumosMayoresController::class, 'actualizarLista'])->name('insumos-mayores.actualizar');
        Route::delete('/ofertas/{id}/anular', [InsumosMayoresController::class, 'anularOferta'])->name('insumos-mayores.anular');
    });

    Route::get('/forzar-tasa', function() {
        \App\Services\TasaCambioService::actualizarTodasLasTasas();
        return "Tasa actualizada manualmente";
    });

    // --- NOTIFICACIONES ---
    Route::get('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.markAllRead');
    Route::get('/notifications/all', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::get('notifications/data', [NotificationController::class, 'getData'])->name('notifications.data');


    // Rutas Web Protegidas por Autenticación (ejemplo estándar con prefijo/middleware)
    Route::middleware(['auth'])->prefix('admin')->group(function () {
        // Listado y almacenamiento
        Route::get('/promociones', [PromocionReglaController::class, 'index'])->name('promociones.index');
        Route::post('/promociones', [PromocionReglaController::class, 'store'])->name('promociones.store');
        
        // Obtener datos individuales para el modal de edición o detalles (AJAX)
        Route::get('/promociones/{id}', [PromocionReglaController::class, 'show'])->name('promociones.show');
        Route::get('/promociones/{id}/edit', [PromocionReglaController::class, 'edit'])->name('promociones.edit');
        
        // Actualizar y eliminar
        Route::put('/promociones/{id}', [PromocionReglaController::class, 'update'])->name('promociones.update');
        Route::delete('/promociones/{id}', [PromocionReglaController::class, 'destroy'])->name('promociones.destroy');
        
        // Cambio rápido de estado (Toggle AJAX)
        Route::patch('/promociones/{id}/toggle', [PromocionReglaController::class, 'toggleActivo'])->name('promociones.toggle');
    });

    Route::middleware(['auth'])->group(function () {
        Route::resource('correlativos', CorrelativoController::class);
    });
    // Auditoría del sistema
    Route::middleware(['auth'])->group(function () {
        Route::get('/auditoria-sistema', [AuditoriaSistemaController::class, 'index'])->name('auditoria.index');
        Route::get('/auditoria-sistema/data', [AuditoriaSistemaController::class, 'getData'])->name('auditoria.data');
    });
});