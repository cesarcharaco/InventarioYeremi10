<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\DetalleVenta;
use App\Models\ModeloVenta;
use App\Models\Categoria;
use App\Models\Credito;
use App\Services\CreditoService;
use App\Services\PrecioService;
use App\Models\Insumos;
use App\Models\InsumosC;
use App\Models\Cliente;
use App\Models\Caja;
use App\Models\AbonoCredito;
use App\Models\AbonoDetalle;
use App\Models\PagoReferencia;
use App\Models\AutorizacionPin;
use App\Models\ConfigOfertas;
use App\Models\User;
use App\Models\Configuracion;
use App\Models\Correlativo;
use App\Models\PromocionRegla;
use App\Notifications\AlertaSistemaNotification;
use App\Notifications\StockBajoNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Hash;

class VentaController extends Controller
{
    public function index(Request $request)
{
    if (Gate::denies('ver-historial-ventas')) {
        return redirect()->back()->with('error', 'Acceso denegado.');
    }

    $user = Auth::user();
    
    // Eager Loading estratégico:
    // Cargamos 'cliente' (que ahora sabemos que tiene su propio id_local)
    // y las nuevas tablas de extensión.
    $query = Venta::with([
        'cliente', 
        'usuario', 
        'local', 
        'infoAdicional', 
        'referencias'
    ]);

    // Lógica de Segmentación por Local
    if (Gate::denies('auditar-cajas')) {
        $local = $user->localActual();
        
        if (!$local) {
             return redirect()->back()->with('error', 'Usuario sin local activo asignado.');
        }

        // Filtramos las ventas del local del usuario
        $query->where('id_local', $local->id);
    }

    // Filtros por Fecha
    if ($request->filled('fecha_desde') && $request->filled('fecha_hasta')) {
        $query->whereBetween('created_at', [
            Carbon::parse($request->fecha_desde)->startOfDay(),
            Carbon::parse($request->fecha_hasta)->endOfDay()
        ]);
    }

    // Filtro por Identificación del Cliente (Usando la relación del modelo que pasaste)
    if ($request->filled('cliente_id')) {
        $query->whereHas('cliente', function($q) use ($request) {
            $q->where('identificacion', 'LIKE', "%{$request->cliente_id}%");
        });
    }

    // Ordenamos por lo más reciente y paginamos
    $ventas = $query->orderBy('id', 'desc')->paginate(20);
    
    return view('ventas.index', compact('ventas'));
}

    
public function create()
{
    if (Gate::denies('operar-caja')) {
        return redirect()->back()->with('error', 'No tienes permiso.');
    }

    // ---------------- CAJA ACTIVA (desde la sesión) ----------------
    // El middleware y el selector dejan aquí la caja elegida.
    $caja = Caja::where('id', session('id_caja_activa'))
        ->where('estado', 'abierta')
        ->first();

    if (!$caja) {
        return redirect()->route('cajas.seleccionar')
            ->with('error', 'Seleccione la caja en la que desea operar.');
    }

    $local = $caja->local;

    if (!$local) {
        return redirect()->route('home')
            ->with('error', 'La caja seleccionada no tiene un local válido.');
    }

    // ---------------- OFERTAS DEL LOCAL ----------------
    $oferta = ConfigOfertas::obtenerActiva($local->id);

    $ofertasActivas = !is_null($oferta);
    $motivoOferta   = $oferta ? $oferta->motivo : '';

    // ---------------- TASA BCV ----------------
    $tasa_bcv = bcv_rate('USD');
    if (!$tasa_bcv || $tasa_bcv <= 0) {
        return redirect()->route('home')->with('error', 'Actualizando valor de TASA BCV');
    }

    // ---------------- CORRELATIVO ----------------
    $ultimo = DB::table('ventas_info_adicional')
        ->where('tipo_documento', 'nota_entrega')
        ->whereNotNull('correlativo_nota')
        ->orderBy('id', 'desc')
        ->first();

    $siguiente = $ultimo ? (intval($ultimo->correlativo_nota) + 1) : 1;
    $correlativo_sugerido = str_pad($siguiente, 7, '0', STR_PAD_LEFT);

    // ---------------- DESCUENTOS ----------------
    $descuentos = [10, 15, 20, 25, 30, 35, 40, 45, 50];

    // ---------------- CLIENTES ----------------
    $clientes = Cliente::where('activo', 'activo')
        ->withSum(['creditos as saldo_pendiente_total' => function ($q) use ($local) {
            $q->where('id_local', $local->id)
              ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado']);
        }], 'saldo_pendiente')
        ->get();

    $categorias   = Categoria::orderBy('categoria', 'asc')->get();
    $modelosVenta = ModeloVenta::orderBy('modelo', 'asc')->get();

    return view('ventas.create', compact(
        'clientes',
        'local',
        'caja',
        'tasa_bcv',
        'correlativo_sugerido',
        'descuentos',
        'ofertasActivas',
        'motivoOferta',
        'categorias',
        'modelosVenta'
    ));
}

   

    public function store(Request $request)
    {
        if (Gate::denies('operar-caja')) {
            return redirect()->back()->with('error', 'No tienes permiso.');
        }

        $request->validate([
            'id_caja'              => 'required|exists:cajas,id',
            'id_cliente'           => 'required|exists:clientes,id',
            'tipo_documento'       => 'required|in:nota_entrega,factura,sin_documento',
            'correlativo_nota'     => 'nullable|string',

            'total_usd'            => 'required|numeric|min:0',
            'total_bs'             => 'required|numeric|min:0',
            'descuento_usd'        => 'nullable|numeric|min:0',
            'descuento_bs'         => 'nullable|numeric|min:0',
            'porcentaje_descuento' => 'nullable|numeric|min:0',

            'pago_usd_efectivo'    => 'nullable|numeric|min:0',
            'pago_bs_efectivo'     => 'nullable|numeric|min:0',
            'pago_zelle_usd'       => 'nullable|numeric|min:0',
            'pago_punto_bs'        => 'nullable|numeric|min:0',
            'pago_pagomovil_bs'    => 'nullable|numeric|min:0',

            'referencia_zelle'     => 'nullable|string|max:255',
            'referencia_pagomovil' => 'nullable|string|max:255',

            'monto_credito_usd'    => 'nullable|numeric|min:0',
            'monto_excedente'      => 'nullable|numeric|min:0',
            'pago_excedente_abono' => 'nullable',

            'observacion'          => 'nullable|string',
            'pin_autorizacion'     => 'nullable|string',

            'articulos'            => 'required|array|min:1',
            'articulos.*.id_insumo'=> 'required|exists:insumos,id',
            'articulos.*.cantidad' => 'required|numeric|min:1',
            'articulos.*.precio_unitario' => 'required|numeric|min:0',
            'articulos.*.porcentaje_descuento_aplicado' => 'nullable|numeric|min:0',
            'articulos.*.promocion_regla_id' => 'nullable'
        ]);

        if ($request->pago_zelle_usd > 0 && empty($request->referencia_zelle)) {
            return redirect()->back()->withInput()->withErrors(['referencia_zelle' => 'La referencia de Zelle es obligatoria al tener un monto asignado.']);
        }
        if ($request->pago_pagomovil_bs > 0 && empty($request->referencia_pagomovil)) {
            return redirect()->back()->withInput()->withErrors(['referencia_pagomovil' => 'La referencia de Pago Móvil es obligatoria al tener un monto asignado.']);
        }

        $user = Auth::user();

        // ---------------- CAJA Y LOCAL DESDE LA CAJA ----------------
        $caja = Caja::where('id', $request->id_caja)
            ->where('estado', 'abierta')
            ->first();

        if (!$caja) {
            return redirect()->back()->withInput()
                ->with('error', 'La caja indicada no está abierta.');
        }

        if ((int) $caja->id_local !== (int) session('id_local_activo')) {
            return redirect()->back()->withInput()
                ->with('error', 'La caja no coincide con el local activo de la sesión.');
        }

        $local = $caja->local;

        if (!$local) {
            return redirect()->back()->withInput()
                ->with('error', 'La caja seleccionada no tiene un local válido.');
        }

        // ---------------- TASA BCV ----------------
        $tasa_bcv = bcv_rate('USD');
        if (!$tasa_bcv || $tasa_bcv <= 0) {
            return redirect()->back()->withInput()
                ->with('error', 'Error crítico: No se pudo obtener la tasa BCV del sistema.');
        }

        $pagosRegistrar = [];

        if ($request->filled('pago_usd_efectivo') && $request->pago_usd_efectivo > 0) {
            $pagosRegistrar[] = [
                'metodo'     => 'Efectivo USD',
                'referencia' => 'S/R',
                'monto_usd'  => (float) $request->pago_usd_efectivo,
                'monto_bs'   => 0,
            ];
        }

        if ($request->filled('pago_bs_efectivo') && $request->pago_bs_efectivo > 0) {
            $montoBs = (float) $request->pago_bs_efectivo;
            $pagosRegistrar[] = [
                'metodo'     => 'Efectivo Bs',
                'referencia' => 'S/R',
                'monto_bs'   => $montoBs,
                'monto_usd'  => $montoBs / $tasa_bcv,
            ];
        }

        if ($request->filled('pago_zelle_usd') && $request->pago_zelle_usd > 0) {
            $pagosRegistrar[] = [
                'metodo'     => 'Zelle',
                'referencia' => $request->referencia_zelle,
                'monto_usd'  => (float) $request->pago_zelle_usd,
                'monto_bs'   => 0,
            ];
        }

        if ($request->filled('pago_punto_bs') && $request->pago_punto_bs > 0) {
            $montoBs = (float) $request->pago_punto_bs;
            $pagosRegistrar[] = [
                'metodo'     => 'Punto',
                'referencia' => 'S/R',
                'monto_bs'   => $montoBs,
                'monto_usd'  => $montoBs / $tasa_bcv,
            ];
        }

        if ($request->filled('pago_pagomovil_bs') && $request->pago_pagomovil_bs > 0) {
            $montoBs = (float) $request->pago_pagomovil_bs;
            $pagosRegistrar[] = [
                'metodo'     => 'Pago Móvil',
                'referencia' => $request->referencia_pagomovil,
                'monto_bs'   => $montoBs,
                'monto_usd'  => $montoBs / $tasa_bcv,
            ];
        }

        DB::beginTransaction();
        try {
            // Bloqueo de la caja en el servidor
            $caja = Caja::where('id', $request->id_caja)
                ->where('estado', 'abierta')
                ->lockForUpdate()
                ->first();

            if (!$caja) {
                throw new \Exception('La caja indicada no está abierta en este local.');
            }
            $id_caja = $caja->id;

            $totalPagosUsd = array_sum(array_column($pagosRegistrar, 'monto_usd'));
            $montoCredito  = (float) ($request->monto_credito_usd ?? 0);
            $totalAFavor   = $totalPagosUsd + $montoCredito;

            $totalUsd       = (float) $request->total_usd;
            $montoExcedente = (float) ($request->monto_excedente ?? 0);
            $totalACobrar   = $totalUsd + $montoExcedente;

            if (abs($totalAFavor - $totalACobrar) > 0.05) {
                throw new \Exception("Inconsistencia financiera. Dinero ingresado/crédito ($" . round($totalAFavor, 2) . ") no cuadra con el valor de venta/excedente ($" . round($totalACobrar, 2) . ").");
            }

            $abonoPagos = ['usd' => 0.0, 'bs' => 0.0, 'punto' => 0.0, 'pm' => 0.0];

            if ($montoExcedente > 0) {
                if ($montoCredito > 0) {
                    throw new \Exception('No se puede registrar excedente en una venta con crédito.');
                }
                if (!$request->has('pago_excedente_abono')) {
                    throw new \Exception('Hay un excedente de $' . round($montoExcedente, 2) . '. Confirme que se registrará a favor del cliente.');
                }

                $restante = round($montoExcedente, 2);

                $tomarBs = function (float $disponibleBs) use (&$restante, $tasa_bcv) {
                    $tomado   = min($disponibleBs, round($restante * $tasa_bcv, 2));
                    $restante = max(0.0, round($restante - ($tomado / $tasa_bcv), 2));
                    return round($tomado, 2);
                };

                $tomadoUsd = min((float) ($request->pago_usd_efectivo ?? 0), $restante);
                $abonoPagos['usd'] = round($tomadoUsd, 2);
                $restante = round($restante - $tomadoUsd, 2);

                if ($restante > 0.009) {
                    $abonoPagos['bs'] = $tomarBs((float) ($request->pago_bs_efectivo ?? 0));
                }
                if ($restante > 0.009) {
                    $abonoPagos['punto'] = $tomarBs((float) ($request->pago_punto_bs ?? 0));
                }
                if ($restante > 0.009 && filled($request->referencia_pagomovil)) {
                    $abonoPagos['pm'] = $tomarBs((float) ($request->pago_pagomovil_bs ?? 0));
                }

                if ($restante > 0.05) {
                    throw new \Exception('El excedente no puede salir de Zelle ni de pagos sin referencia. Ajuste los montos.');
                }
            }

            $correlativoFiscal = null;
            $correlativoNota   = null;

            if ($request->tipo_documento === 'nota_entrega') {
                $ultimoNota = DB::table('ventas_info_adicional')
                    ->where('tipo_documento', 'nota_entrega')
                    ->whereNotNull('correlativo_nota')
                    ->orderBy('id', 'desc')
                    ->lockForUpdate()
                    ->first();

                $siguiente       = $ultimoNota ? (intval($ultimoNota->correlativo_nota) + 1) : 1;
                $correlativoNota = str_pad($siguiente, 7, '0', STR_PAD_LEFT);
                $codigo          = 'NE-' . $correlativoNota;

                if (Venta::where('codigo_factura', $codigo)->exists()) {
                    throw new \Exception("Conflicto de correlativo en Nota de Entrega, intente nuevamente.");
                }
            } elseif ($request->tipo_documento === 'factura') {
                $correlativoFiscal = Correlativo::where('estado', 'disponible')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->first();

                if (!$correlativoFiscal) {
                    throw new \Exception("No hay correlativos fiscales disponibles en el sistema. Debe cargar un nuevo lote.");
                }

                $codigo = 'FAC-' . $correlativoFiscal->numero_factura;
                if (Venta::where('codigo_factura', $codigo)->exists()) {
                    throw new \Exception("Conflicto de correlativo fiscal, intente nuevamente.");
                }
            } else {
                $codigo = 'V-' . uniqid();
            }

            $venta = Venta::create([
                'codigo_factura'    => $codigo,
                'id_cliente'        => $request->id_cliente,
                'id_user'           => $user->id,
                'id_local'          => $local->id,
                'id_caja'           => $id_caja,
                'pago_usd_efectivo' => max(0, round((float) ($request->pago_usd_efectivo ?? 0) - $abonoPagos['usd'], 2)),
                'pago_bs_efectivo'  => max(0, round((float) ($request->pago_bs_efectivo ?? 0) - $abonoPagos['bs'], 2)),
                'monto_credito_usd' => $request->monto_credito_usd ?? 0,
                'total_usd'         => $request->total_usd,
                'estado'            => 'completada',
                'observacion'       => $request->observacion
            ]);

            if ($correlativoFiscal) {
                $correlativoFiscal->update([
                    'estado'    => 'usado',
                    'venta_id'  => $venta->id,
                    'fecha_uso' => now()
                ]);
            }

            $totalBs       = (float) $request->total_bs;
            $baseImponible = $totalBs / 1.16;
            $iva           = $baseImponible * 0.16;

            $venta->infoAdicional()->create([
                'tipo_documento'       => $request->tipo_documento,
                'correlativo_nota'     => $request->tipo_documento === 'factura' ? $correlativoFiscal->numero_factura : $correlativoNota,
                'numero_control'       => $correlativoFiscal ? $correlativoFiscal->numero_control : null,
                'porcentaje_descuento' => $request->porcentaje_descuento ?? 0,
                'monto_descuento_usd'  => $request->descuento_usd ?? 0,
                'base_imponible_bs'    => $baseImponible,
                'iva_bs'               => $iva,
                'aplica_abono'         => $montoExcedente > 0
            ]);

            if ($request->filled('referencia_zelle')) {
                $venta->referencias()->create([
                    'metodo'     => 'Zelle',
                    'referencia' => $request->referencia_zelle,
                    'monto_bs'   => 0,
                    'monto_usd'  => $request->pago_zelle_usd ?? 0,
                ]);
            }

            $pmVentaBs = round((float) ($request->pago_pagomovil_bs ?? 0) - $abonoPagos['pm'], 2);
            if ($request->filled('referencia_pagomovil') && $pmVentaBs > 0) {
                $venta->referencias()->create([
                    'metodo'     => 'Pago Móvil',
                    'referencia' => $request->referencia_pagomovil,
                    'monto_bs'   => $pmVentaBs,
                    'monto_usd'  => round($pmVentaBs / $tasa_bcv, 2),
                ]);
            }

            $puntoVentaBs = round((float) ($request->pago_punto_bs ?? 0) - $abonoPagos['punto'], 2);
            if ($puntoVentaBs > 0) {
                $venta->referencias()->create([
                    'metodo'     => 'Punto',
                    'referencia' => 'S/R',
                    'monto_bs'   => $puntoVentaBs,
                    'monto_usd'  => round($puntoVentaBs / $tasa_bcv, 2),
                ]);
            }

            $gerentes = User::whereIn('role', ['admin', 'encargado', 'almacenista'])->get();

            // [AJUSTE PRECIO] Fecha para validar vigencia de promociones
            $hoy = Carbon::today();

            foreach ($request->articulos as $item) {
                $insumoBase = Insumos::find($item['id_insumo']);
                $existencia = InsumosC::where('id_insumo', $item['id_insumo'])
                                       ->where('id_local', $local->id)
                                       ->lockForUpdate()
                                       ->first();

                if (!is_numeric($item['cantidad']) || $item['cantidad'] <= 0 || !$existencia || $existencia->cantidad < $item['cantidad']) {
                    $nombreProducto = $insumoBase ? "{$insumoBase->producto} ({$insumoBase->descripcion})" : "Producto desconocido";
                    throw new \Exception("Stock insuficiente o inválido para: " . $nombreProducto);
                }

                // [AJUSTE PRECIO] Validación del precio en el servidor
                if (!$insumoBase) {
                    throw new \Exception('Producto desconocido en el carrito.');
                }

                $ajusteVigente = $insumoBase->ajusteVigente;
                $precioLista   = PrecioService::lista(
                    (float) $insumoBase->precio_venta_usd,
                    optional($ajusteVigente)->tipo,
                    optional($ajusteVigente)->valor
                );

                $pctPromo = 0.0;
                if (!empty($item['promocion_regla_id'])) {
                    $promo = PromocionRegla::where('id', $item['promocion_regla_id'])
                        ->where('local_id', $local->id)
                        ->where('activo', 1)
                        ->whereDate('fecha_inicio', '<=', $hoy)
                        ->whereDate('fecha_fin', '>=', $hoy)
                        ->where(function ($q) use ($insumoBase) {
                            $q->where(function ($s) use ($insumoBase) {
                                $s->where('alcance', 'insumo')
                                  ->where('referencia_id', $insumoBase->id);
                            })->orWhere(function ($s) use ($insumoBase) {
                                $s->where('alcance', 'categoria')
                                  ->where('referencia_id', $insumoBase->categoria_id);
                            });
                        })
                        ->first();

                    if (!$promo) {
                        throw new \Exception("La promoción de {$insumoBase->producto} ya no está vigente. Vuelva a agregar el producto al carrito.");
                    }
                    $pctPromo = (float) $promo->porcentaje_descuento;
                }

                $precioEsperado = round($precioLista * (1 - $pctPromo / 100), 2);

                if (abs($precioEsperado - (float) $item['precio_unitario']) > 0.01) {
                    throw new \Exception("El precio de {$insumoBase->producto} cambió. Vuelva a agregarlo al carrito.");
                }

                $venta->detalles()->create([
                    'id_insumo'                     => $item['id_insumo'],
                    'cantidad'                      => $item['cantidad'],
                    'precio_unitario'               => $item['precio_unitario'],
                    // [AJUSTE PRECIO] Trazabilidad del precio base y del ajuste aplicado
                    'precio_base_usd'               => $insumoBase->precio_venta_usd,
                    'ajuste_precio_id'              => optional($ajusteVigente)->id,
                    'subtotal'                      => round($item['cantidad'] * $item['precio_unitario'], 2),
                    'promocion_regla_id'            => !empty($item['promocion_regla_id']) ? $item['promocion_regla_id'] : null,
                    'porcentaje_descuento_aplicado' => $pctPromo,
                ]);

                $existencia->decrement('cantidad', $item['cantidad']);
                $nuevaCantidad = $existencia->fresh()->cantidad;

                if ($insumoBase && $nuevaCantidad <= $insumoBase->stock_min) {
                    $detalles = [
                        'titulo'  => '¡Stock Agotándose!',
                        'mensaje' => "{$insumoBase->producto} quedó en {$nuevaCantidad} unidades en {$local->nombre}.",
                        'url'     => route('insumos.index', ['buscar' => $insumoBase->serial]),
                        'icono'   => 'fas fa-exclamation-triangle text-danger'
                    ];

                    foreach ($gerentes as $gerente) {
                        $gerente->notify(new StockBajoNotification($detalles));
                    }
                }
            }

            if ($montoExcedente > 0) {
                $cliente  = Cliente::lockForUpdate()->findOrFail($request->id_cliente);
                $servicio = app(CreditoService::class);

                $detalleAbono = 'Excedente de venta ' . $codigo;
                if ($abonoPagos['pm'] > 0) {
                    $detalleAbono .= ' | Ref. PM: ' . $request->referencia_pagomovil;
                }

                $abonoExc = AbonoCredito::create([
                    'id_cliente'        => $cliente->id,
                    'id_user'           => $user->id,
                    'id_caja'           => $id_caja,
                    'id_local'          => $local->id,
                    'monto_total_usd'   => round($montoExcedente, 2),
                    'pago_usd_efectivo' => $abonoPagos['usd'],
                    'pago_bs_efectivo'  => $abonoPagos['bs'],
                    'pago_punto_bs'     => $abonoPagos['punto'],
                    'pago_pagomovil_bs' => $abonoPagos['pm'],
                    'detalles'          => Str::limit($detalleAbono, 190, ''),
                    'estado'            => 'Realizado',
                    'registrado_en'     => now(),
                ]);

                $sobrante = $servicio->aplicarFIFO($cliente->id, $local->id, $montoExcedente, $abonoExc);
                if ($sobrante > 0) {
                    $servicio->acreditarAnticipo($cliente->id, $local->id, $sobrante, $id_caja);
                }
            }

            if ($montoCredito > 0) {
                $cliente  = Cliente::lockForUpdate()->findOrFail($request->id_cliente);
                $servicio = app(CreditoService::class);

                $anticipo = Credito::where('id_cliente', $cliente->id)
                    ->where('id_local', $local->id)
                    ->where('estado', 'anticipo')
                    ->lockForUpdate()->first();

                $montoCredito         = round($montoCredito, 2);
                $favorLocal           = $anticipo ? round((float) $anticipo->saldo_a_favor, 2) : 0.0;
                $montoAbonadoConFavor = round(min($montoCredito, $favorLocal), 2);
                $nuevoSaldoPendiente  = round($montoCredito - $montoAbonadoConFavor, 2);

                $credito = Credito::create([
                    'id_venta'           => $venta->id,
                    'id_cliente'         => $cliente->id,
                    'id_local'           => $local->id,
                    'monto_inicial'      => $montoCredito,
                    'saldo_pendiente'    => $nuevoSaldoPendiente,
                    'saldo_a_favor'      => 0,
                    'fecha_vencimiento'  => now()->addDays(15),
                    'estado'             => $nuevoSaldoPendiente > 0 ? 'pendiente' : 'pagado',
                    'tasa_cambio_origen' => $tasa_bcv,
                ]);

                if ($montoAbonadoConFavor > 0) {
                    $servicio->debitarAnticipo($cliente->id, $local->id, $montoAbonadoConFavor);

                    $abono = AbonoCredito::create([
                        'id_cliente'        => $cliente->id,
                        'id_user'           => $user->id,
                        'id_caja'           => $id_caja,
                        'id_local'          => $local->id,
                        'monto_total_usd'   => $montoAbonadoConFavor,
                        'pago_usd_efectivo' => 0,
                        'pago_bs_efectivo'  => 0,
                        'pago_punto_bs'     => 0,
                        'pago_pagomovil_bs' => 0,
                        'detalles'          => 'Saldo a favor local aplicado a venta ' . $codigo,
                        'estado'            => 'Realizado',
                        'registrado_en'     => now(),
                    ]);

                    AbonoDetalle::create([
                        'id_abono'           => $abono->id,
                        'id_credito'         => $credito->id,
                        'monto_aplicado_usd' => $montoAbonadoConFavor,
                    ]);
                }

                $mensajeNotificacion = ($nuevoSaldoPendiente > 0)
                    ? "Venta {$codigo} a crédito: neto {$nuevoSaldoPendiente}$ (cubierto {$montoAbonadoConFavor}$ con saldo a favor de {$local->nombre})."
                    : "Venta {$codigo} a crédito de {$montoCredito}$ saldada con el saldo a favor del cliente en {$local->nombre}.";

                $detalles = [
                    'titulo'  => '💸 Nueva Venta a Crédito / Cruce de Saldo',
                    'mensaje' => $mensajeNotificacion,
                    'url'     => route('creditos.show', ['id' => $cliente->id, 'local' => $local->id]),
                    'icono'   => 'fas fa-hand-holding-usd text-info',
                ];

                foreach ($gerentes as $gerente) {
                    $gerente->notify(new AlertaSistemaNotification($detalles));
                }
            }

            DB::commit();

            if (in_array($request->tipo_documento, ['nota_entrega', 'factura'])) {
                $tipoNombre = $request->tipo_documento === 'factura' ? 'Factura' : 'Nota de Entrega';
                return redirect()->route('ventas.create')
                    ->with('success', "Venta {$codigo} guardada exitosamente.")
                    ->with('imprimir_documento', [
                        'venta_id' => $venta->id,
                        'codigo'   => $codigo,
                        'tipo'     => $tipoNombre,
                    ]);
            }

            return redirect()->route('ventas.create')->with('success', "Venta {$codigo} guardada exitosamente.");

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withInput()->with('error', 'Error en transacción: ' . $e->getMessage());
        }
    }


    public function show($id)
    {
        // Cargamos 'infoAdicional' para acceder a tipo_documento, correlativo_nota y numero_control
        $venta = Venta::with([
            'cliente', 
            'detalles.insumo', 
            'usuario', 
            'local', 
            'credito', 
            'infoAdicional'
        ])->findOrFail($id);
        
        // Si utilizas la misma vista para ambos documentos, solo pasas $venta
        return view('ventas.show', compact('venta'));
    }

    public function solicitarPin(Request $request)
    {
        $user = Auth::user();
        $local = $user->localActual();

        // 1. Validar que el local exista
        if (!$local) {
            return response()->json([
                'success' => false, 
                'message' => 'No se encontró un local activo para solicitar el PIN.'
            ], 422);
        }

        // 2. Generar PIN de 6 dígitos en texto plano
        $pinPlano = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);

        // 3. Guardar el PIN en texto plano (sin Hash::make)
        AutorizacionPin::updateOrCreate(
            [
                'id_local' => $local->id,
            ],
            [
                'vendedor'   => $user->name, 
                'pin'        => $pinPlano, // <-- Se guarda legible (ej: 123456)
                'monto'      => $request->monto_total,
                'cliente'    => $request->cliente_nombre,
                'estado'     => 'activo',
                'updated_at' => now()
            ]
        );

        // 4. Obtener los IDs de usuarios asignados al local
        $usuariosLocalIds = DB::table('users_has_local')
            ->where('id_local', $local->id)
            ->pluck('id_user');

        // 5. Buscar administradores y encargados del local
        $destinatarios = User::where('role', 'admin')
            ->orWhere(function($query) use ($usuariosLocalIds) {
                $query->where('role', 'encargado')
                      ->whereIn('id', $usuariosLocalIds);
            })
            ->get();

        // 6. Preparar mensaje para notificación
        $detalles = [
            'titulo'  => '🔐 Solicitud de PIN de Autorización',
            'mensaje' => "{$user->name} en {$local->nombre} solicita PIN para venta de {$request->monto_total}$.",
            'url'     => route('notifications.index'),
            'icono'   => 'fas fa-key text-warning'
        ];

        try {
            foreach ($destinatarios as $destinatario) {
                $destinatario->notify(new AlertaSistemaNotification($detalles));
            }
        } catch (\Exception $e) {
            \Log::error('Error enviando notificación de PIN: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true, 
            'message' => 'PIN generado y enviado exitosamente.'
        ]);
    }

    public function verificarPin(Request $request)
    {
        $user = Auth::user();
        $local = $user->localActual();

        if (!$local) {
            return response()->json([
                'success' => false, 
                'message' => 'No se encontró un local activo para validar el PIN.'
            ], 422);
        }

        $pinIngresado = trim($request->pin);

        if (empty($pinIngresado)) {
            return response()->json([
                'success' => false, 
                'message' => 'Debe ingresar el código PIN.'
            ], 422);
        }

        return DB::transaction(function () use ($local, $pinIngresado) {
            $auth = AutorizacionPin::where('id_local', $local->id)
                        ->where('estado', 'activo')
                        ->lockForUpdate()
                        ->latest('updated_at')
                        ->first();

            // Compara el PIN ingresado directamente en texto plano
            if ($auth && $auth->pin === $pinIngresado) {
                $auth->update(['estado' => 'usado']); 
                return response()->json(['success' => true]);
            }

            return response()->json([
                'success' => false, 
                'message' => 'El PIN de autorización no es válido, ya fue utilizado o expiró.'
            ], 422);
        });
    }


    public function getProximoCorrelativo()
    {
        // Consultamos el último correlativo en nuestra tabla de extensión
        $ultimo = DB::table('ventas_info_adicional')
            ->whereNotNull('correlativo_nota')
            ->orderBy('id', 'desc')
            ->select('correlativo_nota')
            ->first();

        $siguienteNumero = $ultimo ? (intval($ultimo->correlativo_nota) + 1) : 1;
        
        // Formateamos a 7 dígitos (ej: 0000001)
        $correlativo = str_pad($siguienteNumero, 7, '0', STR_PAD_LEFT);

        return response()->json([
            'correlativo' => $correlativo
        ]);
    }

    public function generarPresupuesto(Request $request)
    {
        try {
            // 1. Obtener la información del cliente
            $cliente = Cliente::find($request->id_cliente);
            
            if (!$cliente) {
                // Cliente genérico por si no se selecciona uno específico en el POS
                $cliente = new Cliente([
                    'nombre'       => 'Cliente Ocasional / General',
                    'identificacion' => 'N/A',
                    'telefono'     => 'N/A',
                    'direccion'    => 'No especificada'
                ]);
            }

            // 2. Procesar los artículos enviados desde el carrito del POS
            $articulosEnviados = $request->input('articulos', []);
            $detallesPresupuesto = [];
            $subtotalGeneral = 0;

            foreach ($articulosEnviados as $item) {
                $cantidad        = $item['cantidad'] ?? 1;
                $precioUnitario  = $item['precio_unitario'] ?? 0;
                $subtotal        = $cantidad * $precioUnitario;
                $subtotalGeneral += $subtotal;

                // Buscar el insumo en base de datos para asegurar datos actualizados
                $insumo = Insumos::find($item['id_insumo'] ?? null);

                $detallesPresupuesto[] = [
                    'nombre'          => $insumo->producto ?? $item['nombre'] ?? 'Producto N/A',
                    'serial'          => $insumo->serial ?? null,
                    'cantidad'        => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'subtotal'        => $subtotal
                ];
            }

            // 3. Cálculos de descuentos y totales
            $porcentajeDescuento = $request->input('porcentaje_descuento', 0);
            $montoDescuento      = ($subtotalGeneral * $porcentajeDescuento) / 100;
            $totalNeto           = $subtotalGeneral - $montoDescuento;

            // 4. Empaquetar variables para la vista Blade
            $data = [
                'cliente'             => $cliente,
                'articulos'           => $detallesPresupuesto,
                'subtotal_general'    => $subtotalGeneral,
                'porcentaje_descuento'=> $porcentajeDescuento,
                'monto_descuento'     => $montoDescuento,
                'total_neto'          => $totalNeto,
                'observacion'         => $request->input('observacion'),
                'fecha_emision'       => Carbon::now(),
                'validez'             => Carbon::now()->addDays(5),
                'generado_por'        => Auth::user()->name ?? 'Sistema'
            ];

            // 5. Renderizar y retornar como PDF optimizado
            $pdf = Pdf::loadView('ventas.presupuesto_pdf', $data);
            $pdf->setPaper('letter', 'portrait');

            return $pdf->stream("Presupuesto_{$cliente->identificacion}.pdf");

        } catch (\Exception $e) {
            return back()->with('error', 'Ocurrió un error al generar el presupuesto: ' . $e->getMessage());
        }
    } 

    public function anular($id)
    {
        try {
            DB::beginTransaction();

            $venta = Venta::with(['detalles', 'credito', 'infoAdicional'])->findOrFail($id);

            if ($venta->estado === 'anulada') {
                return response()->json([
                    'success' => false, 
                    'message' => 'Esta venta ya se encuentra anulada.'
                ], 422);
            }

            // 1. Cambiar el estado de la venta
            $venta->estado = 'anulada';
            $venta->save();

            // 2. Devolver el stock al local correspondiente
            foreach ($venta->detalles as $detalle) {
                // Validar cantidad antes de procesar
                if (!is_numeric($detalle->cantidad) || $detalle->cantidad <= 0) {
                    Log::warning("Cantidad inválida al anular venta {$venta->id}, insumo {$detalle->id_insumo}");
                    continue;
                }

                $insumoCantidad = DB::table('insumos_has_cantidades')
                    ->where('id_insumo', $detalle->id_insumo)
                    ->where('id_local', $venta->id_local)
                    ->first();

                if ($insumoCantidad) {
                    DB::table('insumos_has_cantidades')
                        ->where('id', $insumoCantidad->id)
                        ->increment('cantidad', $detalle->cantidad);
                } else {
                    // Registrar en logs si el insumo no existe en el local
                    Log::warning("Intento de devolución de stock en insumo inexistente: Venta {$venta->id}, insumo {$detalle->id_insumo}, local {$venta->id_local}");
                }
            }



            // 3. Manejar créditos asociados si existen
            if ($venta->credito) {
                $venta->credito->update([
                    'estado' => 'anulado',
                    'saldo_pendiente' => 0
                ]);
            }

            // 4. Liberar o anular correlativo de factura/nota si aplica
            if ($venta->infoAdicional && $venta->infoAdicional->correlativo_nota) {
                DB::table('correlativos')
                    ->where('venta_id', $venta->id)
                    ->update(['estado' => 'anulado', 'venta_id' => null]);
            }

            DB::commit();

            return response()->json([
                'success' => true, 
                'message' => 'Venta anulada exitosamente y stock devuelto al inventario.'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false, 
                'message' => 'Ocurrió un error al anular la venta: ' . $e->getMessage()
            ], 500);
        }
    }

    public function buscarInsumos(Request $request)
    {
        if (Gate::denies('operar-caja')) {
            return response()->json(['results' => []], 403);
        }

        $local = Auth::user()->localActual();
        if (!$local) {
            return response()->json(['results' => []]);
        }

        $term  = trim((string) $request->get('q', ''));
        $words = preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY);
        $hoy   = Carbon::today();
        $tasa  = (float) bcv_rate('USD');

        $query = Insumos::with(['existencias' => function ($q) use ($local) {
                $q->where('id_local', $local->id);
            }])
            ->leftJoin('promociones_reglas as pr', function ($join) use ($local, $hoy) {
                $join->where('pr.local_id', $local->id)
                     ->where('pr.activo', 1)
                     ->whereDate('pr.fecha_inicio', '<=', $hoy)
                     ->whereDate('pr.fecha_fin', '>=', $hoy)
                     ->where(function ($q) {
                         $q->where(function ($sub) {
                             $sub->where('pr.alcance', 'insumo')
                                 ->whereColumn('pr.referencia_id', 'insumos.id');
                         })->orWhere(function ($sub) {
                             $sub->where('pr.alcance', 'categoria')
                                 ->whereColumn('pr.referencia_id', 'insumos.categoria_id');
                         });
                     });
            })
            ->leftJoin('insumo_ajustes_precio as ap', function ($join) {
                $join->on('ap.insumo_id', '=', 'insumos.id')
                     ->where('ap.activo', 1)
                     ->whereRaw('ap.id = (SELECT MAX(x.id) FROM insumo_ajustes_precio x WHERE x.insumo_id = insumos.id AND x.activo = 1)');
            })
            ->whereHas('existencias', function ($q) use ($local) {
                $q->where('id_local', $local->id)->where('cantidad', '>', 0);
            })
            ->select(
                'insumos.*',
                'pr.id as promocion_regla_id',
                DB::raw('COALESCE(pr.porcentaje_descuento, 0) as porcentaje_descuento'),
                DB::raw('CASE WHEN pr.id IS NOT NULL THEN 1 ELSE 0 END as en_oferta'),
                'ap.id as ajuste_precio_id',
                'ap.tipo as ajuste_tipo',
                'ap.valor as ajuste_valor'
            );

        foreach ($words as $w) {
            $like = '%' . $w . '%';
            $query->where(function ($q) use ($like) {
                $q->where('insumos.producto', 'like', $like)
                  ->orWhere('insumos.descripcion', 'like', $like)
                  ->orWhere('insumos.serial', 'like', $like);
            });
        }

        // El serial exacto va primero (útil para el lector de código de barras)
        if ($term !== '') {
            $query->orderByRaw('insumos.serial = ? DESC', [$term]);
        }

        $items = $query->orderBy('insumos.producto')
            ->limit(20)
            ->get()
            ->unique('id')
            ->values()
            ->map(function ($p) use ($tasa) {
                $stock = optional($p->existencias->first())->cantidad ?? 0;

                $base  = (float) $p->precio_venta_usd;
                $lista = PrecioService::lista($base, $p->ajuste_tipo, $p->ajuste_valor);
                $pct   = (float) $p->porcentaje_descuento;
                $final = $p->en_oferta
                    ? round($lista * (1 - $pct / 100), 2)
                    : $lista;

                return [
                    'id'                   => (string) $p->id,
                    'text'                 => $p->producto,
                    'producto'             => $p->producto,
                    'descripcion'          => $p->descripcion,
                    'serial'               => $p->serial,
                    'bcv'                  => $lista,
                    'bs'                   => $tasa > 0 ? round($lista * $tasa, 2) : (float) $p->precio_venta_bs,
                    'precio_base_usd'      => $base,
                    'ajuste_precio_id'     => $p->ajuste_precio_id,
                    'stock'                => (int) $stock,
                    'en_oferta'            => (int) $p->en_oferta,
                    'precio_oferta'        => $final,
                    'porcentaje_descuento' => $pct,
                    'promocion_regla_id'   => $p->promocion_regla_id,
                ];
            });

        return response()->json(['results' => $items]);
    }
}