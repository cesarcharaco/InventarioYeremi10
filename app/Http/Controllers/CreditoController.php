<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\Credito;
use App\Models\AbonoCredito;
use App\Models\AbonoDetalle;
use App\Models\CreditoInteres;
use App\Models\Caja;
use App\Models\CajaMovimiento;
use App\Models\Cliente;
use App\Models\Local;
use App\Models\DetalleVenta;
use App\Models\AutorizacionPin;
use App\Models\User;
use App\Models\Insumos;
use App\Models\InsumosC;
use App\Models\Correlativo;
use App\Services\CreditoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Notifications\AlertaSistemaNotification;

class CreditoController extends Controller
{
   public function index(Request $request)
   {
       Gate::authorize('ver-creditos');
       $user    = auth()->user();
       $esAdmin = $user->esAdmin();

       $misLocales = $esAdmin
           ? Local::pluck('id')->map(fn($i) => (int) $i)->toArray()
           : array_map('intval', $user->idsLocalesActivos());

       $idLocal = $request->input('local');
       $idLocal = ($idLocal && in_array((int) $idLocal, $misLocales, true)) ? (int) $idLocal : null;

       if ($idLocal) {
           $localesFiltro = [$idLocal];
       } else {
           $localesFiltro = $esAdmin ? null : $misLocales;   // null = admin sin filtro
       }

       // Alcance por local: cualquier estado (incluye historial)
       $filtroLocal = function ($q) use ($localesFiltro) {
           if ($localesFiltro === null) {
               return;
           }
           $q->whereHas('venta', fn($v) => $v->whereIn('id_local', $localesFiltro));
       };

       // Solo deuda o anticipo vigente
       $filtroActivos = function ($q) use ($filtroLocal) {
           $filtroLocal($q);
           $q->whereIn('estado', ['pendiente', 'anticipo']);
       };

       // Clientes con CUALQUIER crédito en el alcance; deuda y favor solo de los activos
       $query = Cliente::whereHas('creditos', $filtroLocal)
           ->with(['creditos' => $filtroActivos])
           ->withSum(['creditos as saldo_total_pendiente' => function ($q) use ($filtroLocal) {
               $filtroLocal($q);
               $q->where('estado', 'pendiente');
           }], 'saldo_pendiente')
           ->withSum(['creditos as saldo_total_favor' => function ($q) use ($filtroLocal) {
               $filtroLocal($q);
               $q->where('estado', 'anticipo')
                 ->where('saldo_a_favor', '>', 0);
           }], 'saldo_a_favor')
           ->orderByDesc('saldo_total_pendiente')
           ->orderBy('nombre');

       if ($request->filled('buscar')) {
           $buscar = $request->buscar;
           $query->where(fn($q) => $q
               ->where('nombre', 'like', "%{$buscar}%")
               ->orWhere('identificacion', 'like', "%{$buscar}%")
               ->orWhere('alias', 'like', "%{$buscar}%"));
       }

       $clientes = $query->get();

       // Locales con cuenta por cliente (para el botón "Ver Detalle" de la Opción A)
       $idsClientes = $clientes->pluck('id');

       $localesPorCliente = Credito::whereIn('id_cliente', $idsClientes)
           ->when($localesFiltro !== null, function ($q) use ($localesFiltro) {
               $q->whereIn('id_local', $localesFiltro);
           })
           ->select('id_cliente', 'id_local')
           ->distinct()
           ->get()
           ->groupBy('id_cliente')
           ->map(fn ($g) => $g->pluck('id_local')->unique()->values());

       $clientes->each(function ($cliente) use ($localesPorCliente) {
           $cliente->locales_con_cuenta = $localesPorCliente->get($cliente->id, collect());
       });

       // Modal: sin cambios (clientes sin crédito activo en el alcance)
       $todosLosClientes = Cliente::whereDoesntHave('creditos', $filtroActivos)
           ->orderBy('nombre')
           ->get();

       $locales = $esAdmin
           ? Local::where('tipo', 'LOCAL')->get()
           : Local::whereIn('id', $misLocales)->get();

       return view('creditos.index', compact('clientes', 'todosLosClientes', 'locales', 'idLocal'));
   }
    
    public function show(Request $request, $id)
    {
        Gate::authorize('ver-creditos');

        $cliente = Cliente::findOrFail($id);
        $idLocal = $this->resolverLocal($request, $cliente);

        // Créditos de la cuenta (cliente, local)
        $creditos = Credito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->with(['venta', 'intereses'])
            ->orderByDesc('created_at')
            ->get();

        // Historial de abonos de la cuenta
        $historialAbonos = AbonoCredito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->with(['usuario', 'detalles'])
            ->orderByDesc('created_at')
            ->get();

        // Historial de indexaciones de la cuenta
        $historialIntereses = CreditoInteres::whereIn('id_credito', $creditos->pluck('id'))
            ->with('administrador')
            ->orderByDesc('aplicado_en')
            ->get();

        // Resumen de la cuenta
        // Visibles: sin anticipos ANT- ya agotados. Vivos: además sin anulados.
        $visibles = $creditos->reject(fn ($c) => $c->estado !== 'anticipo'
            && str_starts_with((string) optional($c->venta)->codigo_factura, 'ANT-'));

        $vivos = $visibles->reject(fn ($c) => $c->estado === 'anulado'
            || optional($c->venta)->estado === 'anulada');

        $idsVivos    = $vivos->pluck('id');
        $noAnticipos = $vivos->where('estado', '!=', 'anticipo');
        $anticipos   = $vivos->where('estado', 'anticipo');

        $totalAbonado = (float) AbonoDetalle::whereIn('id_credito', $idsVivos)
            ->whereHas('abono', fn ($q) => $q->where('estado', 'Realizado'))
            ->sum('monto_aplicado_usd');

        $deudaGlobal = (float) Credito::where('id_cliente', $cliente->id)
            ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
            ->sum('saldo_pendiente');

        $resumen = [
            'monto_inicial'   => (float) $noAnticipos->sum('monto_inicial'),
            'total_intereses' => (float) CreditoInteres::whereIn('id_credito', $idsVivos)->where('estado', 'aplicado')->sum('monto_interes'),
            'total_abonado'   => $totalAbonado,
            'deuda_total'     => (float) $noAnticipos->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])->sum('saldo_pendiente'),
            'saldo_pendiente' => (float) $noAnticipos->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])->sum('saldo_pendiente'),
            'saldo_a_favor'   => (float) $anticipos->sum('saldo_a_favor'),
            'deuda_global'    => $deudaGlobal,
        ];

        
        // Locales para el selector del admin
        $locales = auth()->user()->esAdmin()
            ? Local::where('tipo', 'LOCAL')->orderBy('nombre')->get()
            : collect();

        $cliente->setRelation('creditos', $visibles->values());

        return view('creditos.show', [
            'cliente' => $cliente,
            'historialAbonos' => $historialAbonos,
            'resumen' => $resumen,
            'historialIntereses' => $historialIntereses,
            'locales' => $locales,
            'local' => $idLocal,
        ]);
    }

    public function registrarAbono(Request $request, $id)
    {
        Gate::authorize('registrar-abono');

        $request->validate([
            'monto_total_usd'   => 'required|numeric|min:0.01',
            'fecha_abono'       => 'required|date|before_or_equal:today',
            'pago_usd_efectivo' => 'nullable|numeric|min:0',
            'pago_bs_efectivo'  => 'nullable|numeric|min:0',
            'pago_punto_bs'     => 'nullable|numeric|min:0',
            'pago_pagomovil_bs' => 'nullable|numeric|min:0',
            'referencia'        => 'nullable|string|max:191',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $creditoReferencia = Credito::lockForUpdate()->findOrFail($id);
                $cliente = Cliente::lockForUpdate()->findOrFail($creditoReferencia->id_cliente);

                $idLocal = (int) $creditoReferencia->id_local;

                $user = auth()->user();
                if (!$user->esAdmin() && !in_array($idLocal, $user->idsLocalesActivos(), true)) {
                    throw new \Exception('No tienes acceso al local de esta cuenta.');
                }

                $caja = $this->obtenerCajaActiva($idLocal, true);
                if (!$caja) {
                    throw new \Exception('No hay una caja abierta en el local de esta cuenta.');
                }

                $tasa = (float) bcv_rate('USD');
                if ($tasa <= 0) {
                    throw new \Exception('La tasa de cambio BCV no es válida.');
                }

                $desgloseUsd = (float) ($request->pago_usd_efectivo ?? 0)
                    + ((float) ($request->pago_bs_efectivo ?? 0)
                        + (float) ($request->pago_punto_bs ?? 0)
                        + (float) ($request->pago_pagomovil_bs ?? 0)) / $tasa;
                $monto = round((float) $request->monto_total_usd, 2);

                if (abs($monto - $desgloseUsd) > 0.05) {
                    throw new \Exception('El desglose de pagos no cuadra con el monto total del abono.');
                }

                $fecha = Carbon::parse($request->fecha_abono)->format('Y-m-d') . ' ' . now()->format('H:i:s');
                $ahora = now();

                $abono = AbonoCredito::create([
                    'id_cliente'        => $cliente->id,
                    'id_user'           => auth()->id(),
                    'id_caja'           => $caja->id,
                    'id_local'          => $idLocal,
                    'monto_total_usd'   => $monto,
                    'pago_usd_efectivo' => round((float) ($request->pago_usd_efectivo ?? 0), 2),
                    'pago_bs_efectivo'  => round((float) ($request->pago_bs_efectivo ?? 0), 2),
                    'pago_punto_bs'     => round((float) ($request->pago_punto_bs ?? 0), 2),
                    'pago_pagomovil_bs' => round((float) ($request->pago_pagomovil_bs ?? 0), 2),
                    'detalles'          => $request->referencia ?? '',
                    'estado'            => 'Realizado',
                    'registrado_en'     => $ahora,
                    'created_at'        => $fecha,
                    'updated_at'        => $ahora,
                ]);

                $excedente = $this->aplicarFIFO($cliente->id, $idLocal, $monto, $abono);

                if ($excedente > 0) {
                    $this->crearOSumarAnticipo($cliente, $idLocal, $caja, $excedente);
                }

                return redirect()->route('creditos.show', ['id' => $cliente->id, 'local' => $idLocal])
                    ->with('success', 'Abono registrado correctamente.');
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Cargar el modal para editar el último abono realizado.
     */
    public function editAbono($id)
    {
        Gate::authorize('editar-abono');

        $abono = AbonoCredito::with('cliente')->findOrFail($id);

        $user = auth()->user();
        if (!$user->esAdmin() && !in_array((int) $abono->id_local, $user->idsLocalesActivos(), true)) {
            return response()->json([
                'success' => false,
                'error'   => 'No tienes acceso al local de esta cuenta.',
            ], 403);
        }

        if ($abono->estado !== 'Realizado') {
            return response()->json([
                'success' => false,
                'error'   => 'Solo se puede editar un abono en estado Realizado.',
            ], 422);
        }

        $ultimoId = $this->obtenerUltimoAbonoOperativoId($abono->id_cliente, $abono->id_local);
        if ((int) $abono->id !== (int) $ultimoId) {
            return response()->json([
                'success' => false,
                'error'   => 'Solo se puede editar el último abono de la cuenta.',
            ], 422);
        }

        if ($abono->esInterno()) {
            return response()->json([
                'success' => false,
                'error'   => 'Este abono es interno (cruce de saldo) y no se puede editar.',
            ], 422);
        }

        $this->validarVentanaEdicionEncargado($abono, $user);

        $caja = $this->obtenerCajaActiva($abono->id_local);
        if (!$caja || (int) $caja->id !== (int) $abono->id_caja) {
            return response()->json([
                'success' => false,
                'error'   => 'La caja del abono no está abierta o no coincide.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'abono'   => [
                'id'                => $abono->id,
                'nombre_cliente'    => $abono->cliente->nombre ?? '',
                'fecha_abono'       => optional($abono->created_at)->format('Y-m-d'),
                'monto_total_usd'   => $abono->monto_total_usd,
                'referencia'        => $abono->detalles,
                'pago_usd_efectivo' => $abono->pago_usd_efectivo,
                'pago_bs_efectivo'  => $abono->pago_bs_efectivo,
                'pago_punto_bs'     => $abono->pago_punto_bs,
                'pago_pagomovil_bs' => $abono->pago_pagomovil_bs,
            ],
        ]);
    }

    public function updateAbono(Request $request, $id)
    {
        Gate::authorize('editar-abono');

        $request->validate([
            'monto_total_usd'   => 'required|numeric|min:0.01',
            'fecha_abono'       => 'required|date|before_or_equal:today',
            'pago_usd_efectivo' => 'nullable|numeric|min:0',
            'pago_bs_efectivo'  => 'nullable|numeric|min:0',
            'pago_punto_bs'     => 'nullable|numeric|min:0',
            'pago_pagomovil_bs' => 'nullable|numeric|min:0',
            'referencia'        => 'nullable|string|max:191',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $abono = AbonoCredito::lockForUpdate()->findOrFail($id);
                $cliente = Cliente::lockForUpdate()->findOrFail($abono->id_cliente);

                if ($abono->estado !== 'Realizado') {
                    throw new \Exception('Solo se puede editar un abono en estado Realizado.');
                }

                $ultimoId = $this->obtenerUltimoAbonoOperativoId($abono->id_cliente, $abono->id_local);
                if ((int) $abono->id !== (int) $ultimoId) {
                    throw new \Exception('Solo se puede editar el último abono de la cuenta.');
                }

                if ($abono->esInterno()) {
                    throw new \Exception('Este abono es interno (cruce de saldo) y no se puede editar.');
                }

                $user = auth()->user();
                if (!$user->esAdmin() && !in_array((int) $abono->id_local, $user->idsLocalesActivos(), true)) {
                    throw new \Exception('No tienes acceso al local de esta cuenta.');
                }

                $this->validarVentanaEdicionEncargado($abono, $user);

                $caja = $this->obtenerCajaActiva($abono->id_local, true);
                if (!$caja || (int) $caja->id !== (int) $abono->id_caja) {
                    throw new \Exception('La caja del abono no está abierta o no coincide.');
                }

                $tasa = (float) bcv_rate('USD');
                if ($tasa <= 0) {
                    throw new \Exception('La tasa de cambio BCV no es válida.');
                }

                $desgloseUsd = (float) ($request->pago_usd_efectivo ?? 0)
                    + ((float) ($request->pago_bs_efectivo ?? 0)
                        + (float) ($request->pago_punto_bs ?? 0)
                        + (float) ($request->pago_pagomovil_bs ?? 0)) / $tasa;
                $monto = round((float) $request->monto_total_usd, 2);

                if (abs($monto - $desgloseUsd) > 0.05) {
                    throw new \Exception('El desglose de pagos no cuadra con el monto total del abono.');
                }

                // 1. Revertir detalles y cualquier excedente que este abono hubiera enviado a anticipo
                $this->revertirDetallesYAnticipoDeAbono($abono);

                // 2. Recalcular créditos de la cuenta tras eliminar los detalles anteriores
                $this->recalcularCreditosCuenta($abono->id_cliente, $abono->id_local);

                // 3. Actualizar cabecera
                $fecha = Carbon::parse($request->fecha_abono)->format('Y-m-d') . ' ' . now()->format('H:i:s');
                $ahora = now();

                $abono->update([
                    'monto_total_usd'   => $monto,
                    'pago_usd_efectivo' => round((float) ($request->pago_usd_efectivo ?? 0), 2),
                    'pago_bs_efectivo'  => round((float) ($request->pago_bs_efectivo ?? 0), 2),
                    'pago_punto_bs'     => round((float) ($request->pago_punto_bs ?? 0), 2),
                    'pago_pagomovil_bs' => round((float) ($request->pago_pagomovil_bs ?? 0), 2),
                    'detalles'          => $request->filled('referencia') ? $request->referencia : $abono->detalles,
                    'created_at'        => $fecha,
                    'updated_at'        => $ahora,
                ]);

                // 4. Reaplicar FIFO y gestionar nuevo excedente si aplica
                $excedente = $this->aplicarFIFO($abono->id_cliente, $abono->id_local, $monto, $abono);

                if ($excedente > 0) {
                    $this->crearOSumarAnticipo($cliente, $abono->id_local, $caja, $excedente);
                }

                return redirect()->route('creditos.show', ['id' => $abono->id_cliente, 'local' => $abono->id_local])
                    ->with('success', 'Abono actualizado correctamente.');
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
    
    public function revalorizar(Request $request, $id)
    {
        $credito = Credito::findOrFail($id);
        return back()->with('info', 'Función de revalorización en desarrollo.');
    }

    /**
     * Anula el último abono realizado del cliente, si su caja está abierta.
     */
    public function anularAbono(Request $request, $id)
    {
        Gate::authorize('anular-abono');

        $request->validate([
            'motivo' => 'required|string|max:255',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $abono = AbonoCredito::lockForUpdate()->findOrFail($id);

                if ($abono->estado !== 'Realizado') {
                    throw new \Exception('Este abono ya no está en estado Realizado.');
                }

                $ultimoId = $this->obtenerUltimoAbonoOperativoId($abono->id_cliente, $abono->id_local);
                if ((int) $abono->id !== (int) $ultimoId) {
                    throw new \Exception('Solo se puede anular el último abono de la cuenta.');
                }

                if ($abono->esInterno()) {
                    throw new \Exception('Este abono es interno (cruce de saldo) y no se puede anular.');
                }

                $user = auth()->user();
                if (!$user->esAdmin() && !in_array((int) $abono->id_local, $user->idsLocalesActivos(), true)) {
                    throw new \Exception('No tienes acceso al local de esta cuenta.');
                }

                $caja = $this->obtenerCajaActiva($abono->id_local, true);
                if (!$caja || (int) $caja->id !== (int) $abono->id_caja) {
                    throw new \Exception('La caja del abono no está abierta o no coincide.');
                }

                // 1. Revertir detalles y excedente en anticipo de la cuenta
                $this->revertirDetallesYAnticipoDeAbono($abono);

                // 2. Recalcular saldos y estados de los créditos de la cuenta
                $this->recalcularCreditosCuenta($abono->id_cliente, $abono->id_local);

                // 3. Marcar abono como anulado
                $abono->update([
                    'estado'     => 'Anulado',
                    'detalles'   => ($abono->detalles ? $abono->detalles . ' | ' : '') . 'ANULADO: ' . $request->motivo,
                    'updated_at' => now(),
                ]);

                return redirect()->route('creditos.show', ['id' => $abono->id_cliente, 'local' => $abono->id_local])
                    ->with('success', 'Abono anulado correctamente.');
            });
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function modalInteres($id)
    {
        if (!auth()->user()->esAdmin()) {
            return response()->json(['error' => 'No autorizado'], 403);
        }

        $credito = Credito::with('cliente')->findOrFail($id);

        // Local de la cuenta: el del crédito; respaldo por la venta si hiciera falta
        $local = $credito->id_local ?? ($credito->venta->id_local ?? null);

        return view('creditos.modals.modal_interes', compact('credito', 'local'))->render();
    }

    public function aplicarInteres(Request $request, $id)
    {
        Gate::authorize('revalorizar-credito');

        // La indexación es solo para admin (decisión del usuario)
        if (!auth()->user()->esAdmin()) {
            return $this->respuestaInteres($request, 'Solo el administrador puede indexar.', true);
        }

        $request->validate([
            'porcentaje' => 'required|numeric|min:0.01|max:100',
            'observacion' => 'nullable|string|max:255',
        ]);

        try {
            $resultado = DB::transaction(function () use ($request, $id) {
                $creditoReferencia = Credito::lockForUpdate()->findOrFail($id);
                $cliente = Cliente::lockForUpdate()->findOrFail($creditoReferencia->id_cliente);

                $idLocal = (int) $creditoReferencia->id_local;

                $user = auth()->user();
                if (!$user->esAdmin() && !in_array($idLocal, $user->idsLocalesActivos(), true)) {
                    throw new \Exception('No tienes acceso al local de esta cuenta.');
                }

                $creditos = Credito::where('id_cliente', $cliente->id)
                    ->where('id_local', $idLocal)
                    ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
                    ->where('saldo_pendiente', '>', 0)
                    ->lockForUpdate()
                    ->get();

                if ($creditos->isEmpty()) {
                    throw new \Exception('No hay créditos pendientes en esta cuenta para indexar.');
                }

                $porcentaje = (float) $request->porcentaje;
                $totalInteres = 0;

                foreach ($creditos as $credito) {
                    $interes = round($credito->saldo_pendiente * ($porcentaje / 100), 2);
                    if ($interes <= 0) continue;

                    CreditoInteres::create([
                        'id_credito' => $credito->id,
                        'id_local' => $idLocal,
                        'id_user' => auth()->id(),
                        'porcentaje' => $porcentaje,
                        'monto_interes' => $interes,
                        'saldo_anterior' => $credito->saldo_pendiente,
                        'saldo_nuevo' => round($credito->saldo_pendiente + $interes, 2),
                        'observacion' => $request->observacion ?? '',
                        'aplicado_en' => now(),
                        'estado' => 'aplicado',
                    ]);

                    $credito->saldo_pendiente = round($credito->saldo_pendiente + $interes, 2);
                    $credito->save();

                    $totalInteres += $interes;
                }

                return [
                    'cliente_id' => $cliente->id,
                    'id_local' => $idLocal,
                    'total' => $totalInteres,
                    'cantidad' => $creditos->count(),
                ];
            });

            $mensaje = "Indexación aplicada: $" . number_format($resultado['total'], 2)
                . " en " . $resultado['cantidad'] . " crédito(s).";

            return $this->respuestaInteres($request, $mensaje, false, $resultado);
        } catch (\Exception $e) {
            return $this->respuestaInteres($request, $e->getMessage(), true);
        }
    }

    /**
     * Respuesta unificada: JSON para AJAX (modal), redirect para formulario normal.
     */
    private function respuestaInteres(Request $request, string $mensaje, bool $esError, array $datos = [])
    {
        if ($request->ajax() || $request->wantsJson()) {
            if ($esError) {
                return response()->json(['message' => $mensaje], 422);
            }
            return response()->json([
                'success' => true,
                'mensaje' => $mensaje,
            ]);
        }

        if ($esError) {
            return back()->with('error', $mensaje);
        }

        return redirect()
            ->route('creditos.show', ['id' => $datos['cliente_id'], 'local' => $datos['id_local']])
            ->with('success', $mensaje);
    }

    public function anularInteres(Request $request, $id)
    {
        Gate::authorize('anular-interes'); // admin y encargado

        $request->validate([
            'observacion' => 'required|string|max:255',
        ]);

        try {
            $resultado = app(CreditoService::class)->anularIndexacion((int) $id, $request->observacion);

            $credito = Credito::findOrFail(CreditoInteres::find($id)->id_credito);

            return redirect()
                ->route('creditos.show', ['id' => $credito->id_cliente, 'local' => $credito->id_local])
                ->with('success', 'Indexación anulada correctamente.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function gestionarSaldo(Request $request, $id)   // conserva tu nombre y parámetros
    {
        $request->validate([
            'tipo_accion' => 'required|in:aplicar,reembolso',
            'id_local'    => auth()->user()->esAdmin() ? 'required|exists:local,id' : 'nullable',
        ]);

        try {
            $idLocal      = $this->resolverLocal($request);
            $idCajaActiva = $this->obtenerCajaActiva($idLocal);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        try {
            $service = new CreditoService();
            $resultado = $service->procesarGestionSaldo(
                $id,
                $request->tipo_accion,
                array_merge($request->all(), ['id_caja' => $idCajaActiva])
            );

            if (($resultado['status'] ?? null) === 'success') {
                return redirect()->back()->with('success', $resultado['message']);
            }

            return redirect()->back()->with('error', $resultado['message'] ?? 'No se pudo completar la operación.');

        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Error al gestionar saldo: ' . $e->getMessage());
        }
    }

    private function obtenerCajaActiva(int $idLocal, bool $bloquear = false)
    {
        $query = Caja::where('id_local', $idLocal)
            ->whereRaw("LOWER(TRIM(estado)) = 'abierta'")
            ->whereNull('fecha_cierre')
            ->orderByDesc('id');

        return $bloquear ? $query->lockForUpdate()->first() : $query->first();
    }

    public function listarProductos($id)  
    {
        $cliente = Cliente::findOrFail($id);
        
        $creditos = Credito::where('id_cliente', $id)
                ->whereIn('estado', ['pendiente', 'anticipo'])
                ->with([
                    'venta.detalles.insumo',
                    'intereses' => function($q) {
                        $q->where('estado', 'aplicado')
                          ->orderBy('aplicado_en', 'asc'); // Ordenar indexaciones por fecha
                    },
                    'abonos' => function($q) {
                        $q->where('abonos_credito.estado', 'Realizado')
                          ->orderBy('abonos_credito.created_at', 'asc'); // Ordenar abonos por fecha
                    }
                ])
                ->orderBy('created_at', 'asc') // Ordenar créditos principales por fecha
                ->get();
        
        // Asignamos el valor del pivot a la propiedad que la vista ya está consumiendo
        foreach ($creditos as $credito) {
            foreach ($credito->abonos as $abono) {
                $abono->monto_pagado_usd = $abono->pivot->monto_aplicado_usd;
            }
        }
        
        return view('creditos.productos', compact('cliente', 'creditos'));
    }

    public function pdfEstadoCuenta(Request $request, $cliente_id)
    {
        Gate::authorize('ver-creditos');

        $cliente = Cliente::findOrFail($cliente_id);
        $idLocal = $this->resolverLocal($request, $cliente);
        $local   = Local::find($idLocal);

        $estadosDeuda = ['pendiente', 'vencido', 'revalorizado'];

        // 1. Créditos vigentes de la cuenta (cliente, local): deuda y saldo a favor
        $creditos = Credito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->whereIn('estado', array_merge($estadosDeuda, ['anticipo']))
            ->with([
                'venta.detalles.insumo',
                'intereses' => fn ($q) => $q->where('estado', 'aplicado'),
            ])
            ->get()
            ->reject(fn ($c) => $c->estado === 'anticipo' && (float) $c->saldo_a_favor <= 0);

        $deudas    = $creditos->where('estado', '!=', 'anticipo');
        $anticipos = $creditos->where('estado', 'anticipo');
        $idsDeuda  = $deudas->pluck('id');

        // 2. Movimientos
        $movimientos = collect();

        foreach ($anticipos as $anticipo) {
            $movimientos->push([
                'fecha'       => $anticipo->created_at,
                'tipo'        => 'ANTICIPO',
                'titulo'      => 'Saldo a favor disponible',
                'monto'       => round((float) $anticipo->saldo_a_favor, 2),
                'observacion' => 'Dinero disponible a favor del cliente',
                'detalles'    => [],
            ]);
        }

        foreach ($deudas as $credito) {
            $detallesProductos = [];
            if ($credito->venta && $credito->venta->detalles) {
                foreach ($credito->venta->detalles as $det) {
                    $nombreProd          = optional($det->insumo)->producto ?? 'Producto / Mercancía';
                    $detallesProductos[] = "{$det->cantidad}x {$nombreProd}";
                }
            }

            $movimientos->push([
                'fecha'       => $credito->created_at,
                'tipo'        => 'CREDITO',
                'titulo'      => !empty($detallesProductos) ? 'Mercancía llevada a crédito' : 'Crédito / Préstamo directo',
                'monto'       => (float) $credito->monto_inicial,
                'observacion' => optional($credito->venta)->observacion ?? '',
                'detalles'    => $detallesProductos,
            ]);

            foreach ($credito->intereses as $interes) {
                $movimientos->push([
                    'fecha'       => Carbon::parse($interes->aplicado_en),
                    'tipo'        => 'INDEXACION',
                    'titulo'      => "Ajuste por inflación ({$interes->porcentaje}%)",
                    'monto'       => (float) $interes->monto_interes,
                    'observacion' => $interes->observacion ?? 'Ajuste de valor aplicado a la deuda',
                    'detalles'    => [],
                ]);
            }
        }

        // 3. Abonos: solo lo aplicado a las deudas vigentes de esta cuenta
        $abonos = AbonoCredito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->where('estado', 'Realizado')
            ->whereHas('detalles', fn ($q) => $q->whereIn('id_credito', $idsDeuda))
            ->with('detalles')
            ->get();

        foreach ($abonos as $abono) {
            $aplicado = round((float) $abono->getRelation('detalles')
                ->whereIn('id_credito', $idsDeuda->all())
                ->sum('monto_aplicado_usd'), 2);

            if ($aplicado <= 0) {
                continue;
            }

            $movimientos->push([
                'fecha'       => $abono->created_at,
                'tipo'        => 'ABONO',
                'titulo'      => $abono->esInterno() ? 'Pago con saldo a favor / ajuste' : 'Abono / Pago recibido',
                'monto'       => $aplicado,
                'observacion' => $abono->getAttributes()['detalles'] ?? '',
                'detalles'    => [],
            ]);
        }

        // 4. Del más reciente al más antiguo
        $movimientos = $movimientos->sortByDesc('fecha')->values();

        // 5. Resumen (monto_inicial + indexaciones - abonado = saldo_pendiente)
        $resumen = [
            'monto_inicial'   => round((float) $deudas->sum('monto_inicial'), 2),
            'total_intereses' => round((float) $deudas->sum(fn ($c) => $c->intereses->sum('monto_interes')), 2),
            'total_abonado'   => round((float) AbonoDetalle::whereIn('id_credito', $idsDeuda)
                ->whereHas('abono', fn ($q) => $q->where('estado', 'Realizado'))
                ->sum('monto_aplicado_usd'), 2),
            'saldo_pendiente' => round((float) $deudas->sum('saldo_pendiente'), 2),
            'saldo_a_favor'   => round((float) $anticipos->sum('saldo_a_favor'), 2),
        ];
        $resumen['neto_a_pagar'] = max(0, round($resumen['saldo_pendiente'] - $resumen['saldo_a_favor'], 2));

        $empresa = Local::first();

        $pdf = Pdf::loadView('creditos.pdf.estado_cuenta', compact(
            'cliente', 'local', 'movimientos', 'resumen', 'empresa'
        ));
        $pdf->setPaper('letter', 'portrait');

        return $pdf->stream("Estado_Cuenta_{$cliente->identificacion}.pdf");
    }
    
    public function storeDirecto(Request $request, $cliente_id, $local = null)
    {
        $cliente = Cliente::findOrFail((int) $cliente_id);
        $idLocal = $local !== null ? (int) $local : (int) $this->resolverLocal($request, $cliente);

        return $this->registrarCreditoDirecto($request, (int) $cliente->id, $idLocal);
    }

    public function storeDirectoGeneral(Request $request)
    {
        $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'id_local'   => auth()->user()->esAdmin() ? 'required|exists:local,id' : 'nullable',
        ]);

        $cliente = Cliente::findOrFail((int) $request->cliente_id);
        $idLocal = (int) $this->resolverLocal($request, $cliente);

        return $this->registrarCreditoDirecto($request, (int) $cliente->id, $idLocal);
    }

    private function registrarCreditoDirecto(Request $request, int $clienteId, int $idLocal)
    {
        $request->validate([
            'monto_credito_usd' => 'required|numeric|min:0.01',
            'fecha_credito'     => 'required|date',
            'observacion'       => 'nullable|string',
            'pin_autorizacion'  => 'nullable|string',
        ]);

        // 1. Validación previa de caja abierta antes de consumir PIN o abrir transacción
        try {
            $cajaPrevia = $this->obtenerCajaActiva($idLocal, false);
            if (!$cajaPrevia) {
                return redirect()->back()->withInput()->with('error', 'No hay una caja abierta en el local seleccionado.');
            }
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        // 2. Validación de PIN si el usuario no tiene permiso avanzado
        if (Gate::denies('gestionar-creditos-avanzado')) {
            $auth = AutorizacionPin::where('id_local', $idLocal)
                ->where('pin', trim((string) $request->pin_autorizacion))
                ->where('estado', 'usado')
                ->first();

            if (!$auth) {
                return redirect()->back()->withInput()->with('error', 'No se encontró una autorización válida para esta operación.');
            }
        }

        $montoSolicitado = round((float) $request->monto_credito_usd, 2);
        $tasaBcv = bcv_rate('USD');
        $fechaCredito = Carbon::parse($request->fecha_credito);

        DB::beginTransaction();

        try {
            // 3. Bloquear cliente y revalidar caja abierta dentro de la transacción
            $cliente = Cliente::lockForUpdate()->findOrFail($clienteId);

            $caja = $this->obtenerCajaActiva($idLocal, true);
            if (!$caja) {
                DB::rollBack();
                return redirect()->back()->withInput()->with('error', 'La caja del local no está abierta.');
            }
            $idCajaActiva = is_object($caja) ? (int) $caja->id : (int) $caja;

            // Bloqueo global de crédito (no afecta abonos)
            if ($cliente->credito_bloqueado) {
                DB::rollBack();
                return redirect()->back()->withInput()->with(
                    'error',
                    'El cliente tiene el crédito bloqueado. Motivo: ' . ($cliente->motivo_bloqueo ?? 'N/A')
                );
            }

            $limiteGlobal = round((float) ($cliente->limite_credito ?? 0), 2);
            if ($limiteGlobal <= 0) {
                DB::rollBack();
                return redirect()->back()->withInput()->with('error', 'El cliente no tiene crédito habilitado (límite de crédito en 0).');
            }

            // 4. Deuda pendiente GLOBAL actual (todos los locales, filas bloqueadas)
            $creditosActivos = Credito::where('id_cliente', $cliente->id)
                ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
                ->lockForUpdate()
                ->get();

            $deudaGlobal = round((float) $creditosActivos->sum('saldo_pendiente'), 2);

            // 5. Saldo a favor ÚNICAMENTE en el local ($idLocal) donde se registra el crédito
            $anticiposLocal = Credito::where('id_cliente', $cliente->id)
                ->where('id_local', $idLocal)
                ->where('estado', 'anticipo')
                ->where('saldo_a_favor', '>', 0)
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $favorLocal = round((float) $anticiposLocal->sum('saldo_a_favor'), 2);

            // Parte del crédito que NO cubre el saldo a favor de este local
            $montoCreditoNeto = max(0.0, round($montoSolicitado - $favorLocal, 2));
            $absorbidoFavor   = round($montoSolicitado - $montoCreditoNeto, 2);

            // 6. Validar límite global usando deuda global actual + parte descubierta
            $deudaProyectada = round($deudaGlobal + $montoCreditoNeto, 2);
            if ($deudaProyectada > ($limiteGlobal + 0.01)) {
                DB::rollBack();

                $msg = 'La deuda global ($' . number_format($deudaGlobal, 2)
                    . ') más el crédito neto a registrar en este local ($' . number_format($montoCreditoNeto, 2)
                    . ') suma $' . number_format($deudaProyectada, 2)
                    . ', excediendo el límite global del cliente ($' . number_format($limiteGlobal, 2) . ').';

                if ($favorLocal > 0) {
                    $msg .= ' (Saldo a favor descontable en este local: $' . number_format($favorLocal, 2) . ').';
                }

                return redirect()->back()->withInput()->with('error', $msg);
            }

            // 7. Venta de soporte y crédito. monto_inicial = monto real digitado;
            //    saldo_pendiente = parte no cubierta por saldo a favor.
            $codigoFactura = 'CRD-' . strtoupper(Str::random(6));

            $venta = new Venta();
            $venta->codigo_factura    = $codigoFactura;
            $venta->id_cliente        = $cliente->id;
            $venta->id_user           = auth()->id();
            $venta->id_local          = $idLocal;
            $venta->id_caja           = $idCajaActiva;
            $venta->pago_usd_efectivo = 0.00;
            $venta->pago_bs_efectivo  = 0.00;
            $venta->monto_credito_usd = $montoSolicitado;
            $venta->total_usd         = $montoSolicitado;
            $venta->estado            = 'completada';
            $venta->observacion       = $request->observacion;
            $venta->created_at        = $fechaCredito;
            $venta->updated_at        = now();
            $venta->save();

            $credito = Credito::create([
                'id_venta'           => $venta->id,
                'id_cliente'         => $cliente->id,
                'id_local'           => $idLocal,
                'monto_inicial'      => $montoSolicitado,
                'saldo_pendiente'    => $montoCreditoNeto,
                'saldo_a_favor'      => 0.00,
                'fecha_vencimiento'  => $fechaCredito->copy()->addDays(15),
                'estado'             => $montoCreditoNeto > 0 ? 'pendiente' : 'pagado',
                'tasa_cambio_origen' => $tasaBcv,
                'created_at'         => $fechaCredito,
                'updated_at'         => now(),
            ]);

            // 8. Descontar saldo a favor ÚNICAMENTE de los anticipos de $idLocal,
            //    dejando un cruce interno trazable por cada anticipo usado.
            $porDescontar = $absorbidoFavor;
            foreach ($anticiposLocal as $anticipo) {
                if ($porDescontar <= 0) {
                    break;
                }

                $disponible = round((float) $anticipo->saldo_a_favor, 2);
                if ($disponible <= 0) {
                    continue;
                }

                $descuento  = round(min($disponible, $porDescontar), 2);
                $nuevoFavor = round($disponible - $descuento, 2);

                if ($nuevoFavor <= 0) {
                    $anticipo->saldo_a_favor   = 0.00;
                    $anticipo->saldo_pendiente = 0.00;
                    $anticipo->estado          = 'pagado';
                } else {
                    $anticipo->saldo_a_favor   = $nuevoFavor;
                    $anticipo->saldo_pendiente = 0.00;
                }
                $anticipo->save();

                $abonoCabecera = AbonoCredito::create([
                    'id_cliente'        => $cliente->id,
                    'id_user'           => auth()->id(),
                    'id_caja'           => $idCajaActiva,
                    'id_local'          => $idLocal,
                    'monto_total_usd'   => $descuento,
                    'pago_usd_efectivo' => 0.00,
                    'pago_bs_efectivo'  => 0.00,
                    'pago_punto_bs'     => 0.00,
                    'pago_pagomovil_bs' => 0.00,
                    'detalles'          => 'Saldo a favor local aplicado (Anticipo #' . $anticipo->id . ')',
                    'estado'            => 'Realizado',
                    'registrado_en'     => $fechaCredito,
                    'created_at'        => $fechaCredito,
                    'updated_at'        => now(),
                ]);

                AbonoDetalle::create([
                    'id_abono'           => $abonoCabecera->id,
                    'id_credito'         => $credito->id,
                    'monto_aplicado_usd' => $descuento,
                    'created_at'         => $fechaCredito,
                    'updated_at'         => now(),
                ]);

                $porDescontar = round($porDescontar - $descuento, 2);
            }

            $this->sincronizarSaldoAFavorCliente($cliente);
            // 9. Notificación a admin y encargados del local
            $gerentes = User::whereIn('role', ['admin', 'encargado'])
                ->where(function ($q) use ($idLocal) {
                    $q->where('role', 'admin')
                        ->orWhereHas('locales', function ($q2) use ($idLocal) {
                            $q2->where('local.id', $idLocal)
                                ->where('users_has_local.status', 'Activo');
                        });
                })
                ->get();

            $detalles = [
                'titulo'  => '💸 Nueva Venta a Crédito Directo',
                'mensaje' => "Se procesó un crédito directo por \${$montoSolicitado} (crédito neto: \${$montoCreditoNeto}) a {$cliente->nombre}.",
                'url'     => route('creditos.show', ['id' => $cliente->id, 'local' => $idLocal]),
                'icono'   => 'fas fa-hand-holding-usd text-info',
            ];

            foreach ($gerentes as $gerente) {
                $gerente->notify(new AlertaSistemaNotification($detalles));
            }

            DB::commit();

            if ($montoCreditoNeto <= 0 && $absorbidoFavor > 0) {
                $msj = 'Operación cubierta en su totalidad ($' . number_format($absorbidoFavor, 2) . ') con el saldo a favor del local.';
            } elseif ($absorbidoFavor > 0) {
                $msj = 'Crédito directo de $' . number_format($montoSolicitado, 2) . ' registrado. Se aplicaron $'
                    . number_format($absorbidoFavor, 2) . ' de saldo a favor en este local; saldo pendiente: $'
                    . number_format($credito->saldo_pendiente, 2) . '.';
            } else {
                $msj = 'Crédito directo de $' . number_format($credito->saldo_pendiente, 2) . ' registrado con éxito.';
            }

            return redirect()->back()->with('success', $msj);
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->withInput()->with('error', 'Ocurrió un error al registrar el crédito directo: ' . $e->getMessage());
        }
    }

    /**
     * Elimina únicamente el último crédito del cliente.
     */
    

    public function destroy($id)
    {
        $user = auth()->user();

        if (!$user || (Gate::denies('gestionar-creditos-avanzado') && !$user->esAdmin())) {
            return redirect()->back()->with(
                'error',
                'No posee autorización suficiente para gestionar o eliminar registros de crédito.'
            );
        }

        try {
            $rescatado = DB::transaction(function () use ($id, $user) {
                $credito = Credito::query()->lockForUpdate()->find($id);

                if (!$credito) {
                    throw new \Exception("No existe un crédito asociado al identificador [{$id}].");
                }

                if ($credito->estado === 'anticipo' || (float) $credito->saldo_a_favor > 0) {
                    throw new \Exception(
                        'No se puede procesar un anticipo desde este flujo. Debe gestionarse desde el abono que lo generó.'
                    );
                }

                $venta = Venta::query()->lockForUpdate()->findOrFail($credito->id_venta);
                $venta->load('detalles');

                if ($credito->estado === 'anulado' || $venta->estado === 'anulada') {
                    throw new \Exception('Este crédito ya fue anulado.');
                }

                $idLocal = (int) $credito->id_local;
                if ($idLocal <= 0) {
                    throw new \Exception("El crédito #{$credito->id} no tiene un local válido asignado.");
                }

                if (!$user->esAdmin() && !in_array($idLocal, $user->idsLocalesActivos(), true)) {
                    throw new \Exception('No tienes acceso al local de esta cuenta.');
                }

                $cliente = Cliente::query()->lockForUpdate()->findOrFail($credito->id_cliente);

                // Solo el último crédito vivo de la cuenta (cliente + local)
                $ultimoCreditoId = $this->obtenerUltimoCreditoId((int) $cliente->id, $idLocal);
                if (!$ultimoCreditoId || (int) $credito->id !== (int) $ultimoCreditoId) {
                    throw new \Exception(
                        'Operación denegada: solo se permite procesar el último crédito registrado para esta cuenta.'
                    );
                }

                // La caja de la venta debe seguir abierta
                $cajaBloqueada = $this->obtenerCajaAbiertaBloqueada($venta->id_caja);
                $cajaModelo    = Caja::find($cajaBloqueada->id);

                $ahora = now();
                $tasa  = (float) ($credito->tasa_cambio_origen ?: bcv_rate('USD'));
                if ($tasa <= 0) {
                    $tasa = (float) bcv_rate('USD');
                }

                // 1. Dinero real que el cliente ya entregó asociado a este crédito
                $totalAbonadoPrevio = round((float) AbonoDetalle::where('id_credito', $credito->id)
                    ->whereHas('abono', fn ($q) => $q->where('estado', 'Realizado'))
                    ->sum('monto_aplicado_usd'), 2);

                $pagoUsdVenta = round((float) ($venta->pago_usd_efectivo ?? 0), 2);
                $pagoBsVenta  = round((float) ($venta->pago_bs_efectivo ?? 0), 2);
                $pagoBsEnUsd  = ($pagoBsVenta > 0 && $tasa > 0) ? round($pagoBsVenta / $tasa, 2) : 0.00;

                $dineroARescatar = round($pagoUsdVenta + $pagoBsEnUsd + $totalAbonadoPrevio, 2);

                // 2. Devolver stock solo si la venta tuvo mercancía
                foreach ($venta->detalles as $detalleVenta) {
                    if (!$detalleVenta->id_insumo || (float) $detalleVenta->cantidad <= 0) {
                        continue;
                    }

                    $localStock = (int) ($venta->id_local ?: $idLocal);

                    $existencia = InsumosC::query()
                        ->where('id_insumo', $detalleVenta->id_insumo)
                        ->where('id_local', $localStock)
                        ->lockForUpdate()
                        ->first();

                    if ($existencia) {
                        $existencia->increment('cantidad', (float) $detalleVenta->cantidad);
                    } else {
                        InsumosC::create([
                            'id_insumo' => $detalleVenta->id_insumo,
                            'id_local'  => $localStock,
                            'cantidad'  => (float) $detalleVenta->cantidad,
                        ]);
                    }
                }

                // 3. Anular venta y crédito (los AbonoDetalle se conservan como historial)
                $venta->update([
                    'estado'      => 'anulada',
                    'observacion' => trim(($venta->observacion ?? '') . " [Venta anulada por eliminación del crédito #{$credito->id}]"),
                    'updated_at'  => $ahora,
                ]);

                $credito->update([
                    'saldo_pendiente' => 0.00,
                    'saldo_a_favor'   => 0.00,
                    'estado'          => 'anulado',
                    'updated_at'      => $ahora,
                ]);

                // 4. Intereses: se marcan, no se borran
                DB::table('credito_intereses')
                    ->where('id_credito', $credito->id)
                    ->where('estado', 'aplicado')
                    ->update([
                        'estado'      => 'anulado',
                        'observacion' => DB::raw(
                            "CONCAT(COALESCE(observacion, ''), ' | ANULADO: eliminación del crédito #{$credito->id}')"
                        ),
                    ]);

                // 5. Rescatar el dinero (FIFO sobre deudas vivas y el resto a anticipo)
                if ($dineroARescatar > 0) {
                    $abonoRescate = AbonoCredito::create([
                        'id_cliente'        => $cliente->id,
                        'id_user'           => $user->id,
                        'id_caja'           => $cajaBloqueada->id,
                        'id_local'          => $idLocal,
                        'monto_total_usd'   => $dineroARescatar,
                        'pago_usd_efectivo' => 0.00,
                        'pago_bs_efectivo'  => 0.00,
                        'pago_punto_bs'     => 0.00,
                        'pago_pagomovil_bs' => 0.00,
                        'detalles'          => "RESCATE POR ANULACION DE CREDITO #{$credito->id} (Venta {$venta->codigo_factura})",
                        'estado'            => 'Realizado',
                        'registrado_en'     => $ahora,
                        'created_at'        => $ahora,
                        'updated_at'        => $ahora,
                    ]);

                    $excedente = $this->aplicarFIFO($cliente->id, $idLocal, $dineroARescatar, $abonoRescate);

                    if ($excedente > 0) {
                        $this->crearOSumarAnticipo($cliente, $idLocal, $cajaModelo, $excedente);
                    }
                }

                // 6. Desvincular movimientos de caja del crédito
                DB::table('caja_movimientos')
                    ->where('id_credito', $credito->id)
                    ->update([
                        'id_credito'  => null,
                        'observacion' => DB::raw(
                            "CONCAT(COALESCE(observacion, ''), ' [Crédito #{$credito->id} Anulado/Eliminado]')"
                        ),
                    ]);

                return $dineroARescatar;
            }, 3);

            $msg = 'Crédito anulado correctamente.';
            if ($rescatado > 0) {
                $msg .= ' Se reasignaron $' . number_format($rescatado, 2) . ' pagados por el cliente.';
            }

            return redirect()->back()->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Ocurrió un problema: ' . $e->getMessage());
        }
    }

    public function historialPorFecha(Request $request, $id)
    {
        Gate::authorize('ver-creditos');

        $request->validate([
            'fecha_inicio' => 'required|date',
            'fecha_fin'    => 'required|date|after_or_equal:fecha_inicio',
        ]);

        $cliente = Cliente::findOrFail($id);
        $idLocal = $this->resolverLocal($request, $cliente);
        $local   = Local::find($idLocal);

        $desde = Carbon::parse($request->fecha_inicio)->startOfDay();
        $hasta = Carbon::parse($request->fecha_fin)->endOfDay();

        $creditosCuenta = Credito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->with('venta.detalles.insumo')
            ->get()
            ->reject(fn ($c) => $c->estado === 'anulado' || optional($c->venta)->estado === 'anulada');

        $idsVivos    = $creditosCuenta->pluck('id')->all();
        $movimientos = collect();

        // Créditos otorgados en el periodo (sin anticipos)
        foreach ($creditosCuenta as $c) {
            $venta = $c->venta;
            $esAnt = $c->estado === 'anticipo' || str_starts_with((string) optional($venta)->codigo_factura, 'ANT-');
            if ($esAnt || !$c->created_at->between($desde, $hasta)) continue;

            $movimientos->push([
                'fecha' => $c->created_at, 'tipo' => 'CREDITO', 'etiqueta' => 'CRÉDITO', 'clase' => 'credito',
                'titulo' => optional($venta)->codigo_factura ?? ('CRD-' . $c->id),
                'productos' => ($venta && $venta->detalles->isNotEmpty())
                    ? $venta->detalles->map(fn ($d) => (optional($d->insumo)->producto ?? 'Producto N/A') . ' x' . $d->cantidad)->all()
                    : [],
                'nota' => optional($venta)->observacion,
                'monto' => (float) $c->monto_inicial, 'signo' => '+',
            ]);
        }

        // Indexaciones del periodo
        $intereses = CreditoInteres::whereIn('id_credito', $idsVivos)
            ->where('estado', 'aplicado')
            ->whereBetween('aplicado_en', [$desde, $hasta])
            ->get();

        foreach ($intereses as $i) {
            $movimientos->push([
                'fecha' => Carbon::parse($i->aplicado_en), 'tipo' => 'INDEXACION', 'etiqueta' => 'AJUSTE', 'clase' => 'interes',
                'titulo' => "Indexación por inflación ({$i->porcentaje}%)", 'productos' => [], 'nota' => $i->observacion,
                'monto' => (float) $i->monto_interes, 'signo' => '+',
            ]);
        }

        // Abonos del periodo: lo aplicado a deudas vivas y el excedente que pasó a saldo a favor
        $abonos = AbonoCredito::where('id_cliente', $cliente->id)
            ->where('id_local', $idLocal)
            ->where('estado', 'Realizado')
            ->whereBetween('created_at', [$desde, $hasta])
            ->with('detalles')
            ->get();

        $pagos = 0.0; $internos = 0.0; $favorGenerado = 0.0;

        foreach ($abonos as $a) {
            $detallesAbono = $a->getRelation('detalles');
            $aplicadoVivo  = round((float) $detallesAbono->whereIn('id_credito', $idsVivos)->sum('monto_aplicado_usd'), 2);
            $aplicadoTotal = round((float) $detallesAbono->sum('monto_aplicado_usd'), 2);
            $excedente     = max(0.0, round((float) $a->monto_total_usd - $aplicadoTotal, 2));
            $interno       = $a->esInterno();
            $textoAbono    = $a->getAttributes()['detalles'] ?? null;

            if ($aplicadoVivo > 0) {
                if ($interno) {
                    $internos += $aplicadoVivo;
                } else {
                    $pagos += $aplicadoVivo;
                }

                $movimientos->push([
                    'fecha'     => $a->created_at,
                    'tipo'      => $interno ? 'INTERNO' : 'ABONO',
                    'etiqueta'  => $interno ? 'CRUCE / AJUSTE' : 'ABONO / PAGO',
                    'clase'     => $interno ? 'anticipo' : 'abono',
                    'titulo'    => $interno ? 'Movimiento interno (saldo a favor / ajuste)' : 'Abono / pago recibido',
                    'productos' => [],
                    'nota'      => $textoAbono,
                    'monto'     => $aplicadoVivo,
                    'signo'     => '-',
                ]);
            }

            if ($excedente > 0) {
                $favorGenerado += $excedente;

                $movimientos->push([
                    'fecha'     => $a->created_at,
                    'tipo'      => 'SALDO_FAVOR',
                    'etiqueta'  => 'SALDO A FAVOR',
                    'clase'     => 'anticipo',
                    'titulo'    => 'Excedente acreditado como saldo a favor',
                    'productos' => [],
                    'nota'      => $textoAbono,
                    'monto'     => $excedente,
                    'signo'     => '',
                ]);
            }
        }

        $creditosPeriodo = (float) $movimientos->where('tipo', 'CREDITO')->sum('monto');
        $indexaciones    = (float) $intereses->sum('monto_interes');

        $resumenPeriodo = [
            'creditos'        => $creditosPeriodo,
            'indexaciones'    => $indexaciones,
            'pagos'           => round($pagos, 2),
            'internos'        => round($internos, 2),
            'favor_generado'  => round($favorGenerado, 2),
            'variacion'       => round($creditosPeriodo + $indexaciones - $pagos - $internos, 2),
            'deuda_actual'    => round((float) $creditosCuenta->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])->sum('saldo_pendiente'), 2),
            'favor_actual'    => round((float) $creditosCuenta->where('estado', 'anticipo')->sum('saldo_a_favor'), 2),
        ];

        $movimientos = $movimientos->sortBy(fn ($m) => $m['fecha']->timestamp)->values();

        $fechaInicio = $desde->toDateString();
        $fechaFin    = $hasta->toDateString();
        $empresa     = Local::first();

        $pdf = Pdf::loadView('creditos.historial_fechas', compact(
            'cliente', 'local', 'movimientos', 'resumenPeriodo', 'fechaInicio', 'fechaFin', 'empresa'
        ));
        $pdf->setPaper('a4', 'portrait');

        return $pdf->stream('historial_' . $cliente->identificacion . '.pdf');
    }

  

    /**
     * Verifica si una caja está cerrada.
     * Si no existe id_caja, se considera inválida/cerrada por seguridad.
     */
    protected function cajaEstaCerrada($idCaja): bool
    {
        if (!$idCaja) {
            return true;
        }

        return DB::table('cajas')
            ->where('id', $idCaja)
            ->where(function ($query) {
                $query->whereRaw('LOWER(estado) = ?', ['cerrada'])
                    ->orWhereNotNull('fecha_cierre');
            })
            ->exists();
    }

    /**
     * Obtiene y bloquea la caja histórica de un registro.
     * Debe invocarse únicamente dentro de DB::transaction().
     */
    protected function obtenerCajaAbiertaBloqueada($idCaja)
    {
        if (!$idCaja) {
            throw new \Exception('El registro no tiene una caja válida asociada.');
        }

        $caja = DB::table('cajas')
            ->where('id', $idCaja)
            ->lockForUpdate()
            ->first();

        if (!$caja) {
            throw new \Exception('No existe la caja asociada al registro.');
        }

        $estadoCaja = strtolower(trim((string) ($caja->estado ?? '')));

        if ($estadoCaja === 'cerrada' || !empty($caja->fecha_cierre)) {
            throw new \Exception(
                'Operación denegada: la caja asociada al registro ya fue cerrada.'
            );
        }

        return $caja;
    }

    /**
     * Obtiene el último abono operativo del cliente.
     * "Último" se define por el ID autoincremental más alto.
     *
     * estado es ENUM('Realizado', 'Anulado'), por eso se consulta
     * explícitamente el único estado editable/anulable.
     */
    private function obtenerUltimoAbonoOperativoId(int $clienteId, int $idLocal): ?int
    {
        return AbonoCredito::where('id_cliente', $clienteId)
            ->where('id_local', $idLocal)
            ->where('estado', 'Realizado')
            ->where(function ($q) {
                $q->where('pago_usd_efectivo', '>', 0)
                    ->orWhere('pago_bs_efectivo', '>', 0)
                    ->orWhere('pago_punto_bs', '>', 0)
                    ->orWhere('pago_pagomovil_bs', '>', 0);
            })
            ->orderByDesc('id')
            ->value('id');
    }

    /**
     * Último crédito VIVO de la cuenta (cliente, local).
     * Excluye anticipos (su id no es cronológico: una sola fila se reutiliza)
     * y créditos ya anulados/eliminados (venta anulada).
     */
    private function obtenerUltimoCreditoId(int $clienteId, int $idLocal): ?int
    {
        return Credito::where('id_cliente', $clienteId)
            ->where('id_local', $idLocal)
            ->where('estado', '!=', 'anticipo')
            ->whereDoesntHave('venta', fn ($q) => $q->where('estado', 'anulada'))
            ->orderByDesc('id')
            ->value('id');
    }

    /**
     * Recalcula el saldo a favor agregado del cliente desde los créditos anticipo.
     * Debe llamarse dentro de una transacción después de bloquear al cliente.
     */
    protected function sincronizarSaldoAFavorCliente(Cliente $cliente): void
    {
        $cliente->saldo_a_favor = round(
            (float) Credito::query()
                ->where('id_cliente', $cliente->id)
                ->where('estado', 'anticipo')
                ->sum('saldo_a_favor'),
            2
        );

        $cliente->updated_at = now();
        $cliente->save();
    }

    private function saldoAFavorDeCuenta(int $clienteId, int $idLocal): float
    {
        return (float) Credito::where('id_cliente', $clienteId)
            ->where('id_local', $idLocal)
            ->where('estado', 'anticipo')
            ->sum('saldo_a_favor');
    }

    public function cobranzaAlertas(Request $request)
    {
        Gate::authorize('ver-creditos');

        $user = auth()->user();
        $esAdmin = $user->esAdmin();

        $localesAsignados = [];
        if (!$esAdmin) {
            $localesAsignados = DB::table('users_has_local')
                ->where('id_user', $user->id)
                ->pluck('id_local')
                ->map(fn ($id) => (int) $id)
                ->toArray();
        }

        $localSeleccionado = $request->filled('id_local') ? (int) $request->input('id_local') : null;

        $localesFiltro = $esAdmin
            ? ($localSeleccionado ? [$localSeleccionado] : null)
            : $localesAsignados;

        $creditosQuery = Credito::query()
            ->with(['cliente', 'venta.local'])
            ->where('estado', 'pendiente')
            ->where('saldo_pendiente', '>', 0)
            ->whereHas('cliente');

        if (!$esAdmin) {
            $creditosQuery->where(function ($q) use ($localesFiltro) {
                $q->whereHas('venta', function ($qVenta) use ($localesFiltro) {
                    $qVenta->whereIn('id_local', $localesFiltro ?: [-1]);
                })->orWhereNull('id_venta');
            });
        } elseif ($localSeleccionado) {
            $creditosQuery->whereHas('venta', function ($qVenta) use ($localSeleccionado) {
                $qVenta->where('id_local', $localSeleccionado);
            });
        }

        $creditosPendientes = $creditosQuery
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $hoy = Carbon::today();

        // Agrupamos por cliente y tomamos su crédito pendiente más antiguo como referencia de antigüedad
        $porCliente = $creditosPendientes->groupBy('id_cliente')->map(function ($creditosCliente) use ($hoy) {
            $creditoMasAntiguo = $creditosCliente->first();
            $fechaMasAntigua = Carbon::parse($creditoMasAntiguo->created_at)->startOfDay();
            $diasAntiguedad = $fechaMasAntigua->diffInDays($hoy);

            $tramo = null;
            if ($diasAntiguedad >= 30) {
                $tramo = '30';
            } elseif ($diasAntiguedad >= 20) {
                $tramo = '20';
            } elseif ($diasAntiguedad >= 15) {
                $tramo = '15';
            }

            if (!$tramo) {
                return null;
            }

            $saldoTotalCliente = round((float) $creditosCliente->sum('saldo_pendiente'), 2);
            $cliente = $creditoMasAntiguo->cliente;

            return [
                'cliente'              => $cliente,
                'cliente_id'           => $cliente->id,
                'nombre'               => $cliente->nombre,
                'alias'                => $cliente->alias,
                'identificacion'       => $cliente->identificacion,
                'saldo_pendiente'      => $saldoTotalCliente,
                'fecha_credito_antiguo'=> $fechaMasAntigua,
                'dias_antiguedad'      => $diasAntiguedad,
                'tramo'                => $tramo,
                'credito_ref_id'       => $creditoMasAntiguo->id,
            ];
        })->filter()->values();

        $grupo30 = $porCliente->where('tramo', '30')->sortByDesc('dias_antiguedad')->values();
        $grupo20 = $porCliente->where('tramo', '20')->sortByDesc('dias_antiguedad')->values();
        $grupo15 = $porCliente->where('tramo', '15')->sortByDesc('dias_antiguedad')->values();

        $totales = [
            'tramo_30' => round((float) $grupo30->sum('saldo_pendiente'), 2),
            'tramo_20' => round((float) $grupo20->sum('saldo_pendiente'), 2),
            'tramo_15' => round((float) $grupo15->sum('saldo_pendiente'), 2),
            'general'  => round((float) $porCliente->sum('saldo_pendiente'), 2),
        ];

        $locales = $esAdmin
            ? Local::where('estado', 'Activo')->orderBy('nombre', 'asc')->get()
            : collect();

        return view('creditos.cobranza_alertas', compact('grupo30','grupo20','grupo15','totales','locales','localSeleccionado','esAdmin'));
    }

    public function pdfNotificacionCobranza(Request $request, $cliente_id)
    {
        Gate::authorize('ver-creditos');

        $cliente = Cliente::findOrFail($cliente_id);

        $creditosPendientes = Credito::with(['venta.local'])
            ->where('id_cliente', $cliente->id)
            ->where('estado', 'pendiente')
            ->where('saldo_pendiente', '>', 0)
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $creditoMasAntiguo = $creditosPendientes->first();
        $fechaDesde = $creditoMasAntiguo
            ? Carbon::parse($creditoMasAntiguo->created_at)->startOfDay()
            : Carbon::today();

        $diasAntiguedad = $fechaDesde->diffInDays(Carbon::today());
        $montoTotalPendiente = round((float) $creditosPendientes->sum('saldo_pendiente'), 2);

        // Determinar el local asociado al crédito pendiente más antiguo (o local activo del usuario)
        $local = optional(optional($creditoMasAntiguo)->venta)->local
            ?? auth()->user()->localActual()
            ?? Local::where('estado', 'Activo')->first();

        // Buscar encargado asignado al local (independientemente de quién genere el PDF)
        $encargado = null;
        if ($local) {
            $encargado = User::where('role', User::ROLE_ENCARGADO)
                ->whereHas('local', function ($q) use ($local) {
                    $q->where('local.id', $local->id)
                      ->where('users_has_local.status', 'activo');
                })
                ->first();
        }

        $empresa = Local::where('estado', 'Activo')->first() ?? Local::first();

        $pdf = Pdf::loadView('creditos.pdf.notificacion_cobranza', compact(
            'cliente',
            'montoTotalPendiente',
            'fechaDesde',
            'diasAntiguedad',
            'local',
            'encargado',
            'empresa'
        ));

        $pdf->setPaper('letter', 'portrait');

        return $pdf->stream("Notificacion_Cobranza_{$cliente->identificacion}.pdf");
    }

    private function resolverLocal(Request $request, ?Cliente $cliente = null): int
    {
        $user = auth()->user();

        if ($user->esAdmin()) {
            $idLocal = (int) ($request->input('id_local') ?: $request->input('local', 0));

            if ($idLocal > 0) {
                $existe = Local::where('id', $idLocal)->where('tipo', 'LOCAL')->exists();
                if (!$existe) {
                    abort(422, 'Debes seleccionar un local válido.');
                }
                return $idLocal;
            }

            // Sin local explícito: primer local con créditos del cliente, o primer LOCAL
            if ($cliente) {
                $primero = Credito::where('id_cliente', $cliente->id)
                    ->whereIn('id_local', Local::where('tipo', 'LOCAL')->pluck('id'))
                    ->orderBy('id_local')
                    ->value('id_local');
                if ($primero) {
                    return (int) $primero;
                }
            }

            $primero = Local::where('tipo', 'LOCAL')->orderBy('id')->value('id');
            if (!$primero) {
                abort(422, 'No hay locales tipo LOCAL configurados.');
            }
            return (int) $primero;
        }

        // No admin
        $locales = $user->idsLocalesActivos();
        if (count($locales) === 1) {
            return (int) $locales[0];
        }

        $idLocal = (int) $request->input('local', 0);
        if ($idLocal > 0 && in_array($idLocal, $locales, true)) {
            return $idLocal;
        }

        abort(403, 'No tienes un local asignado o el local indicado no es válido.');
    }

    private function verificarAccesoLocalAbono(AbonoCredito $abono): int
    {
        $caja = Caja::findOrFail($abono->id_caja);
        $user = auth()->user();

        if (!$user->esAdmin()
            && !in_array((int) $caja->id_local, $user->idsLocalesActivos(), true)) {
            throw new \Exception('No tienes acceso al local de este abono.');
        }

        return (int) $caja->id_local;
    }

    /**
     * Aplica un monto por FIFO dentro de una cuenta (cliente, local).
     * Estados: pendiente, vencido, revalorizado; saldo > 0.
     * Devuelve el excedente que no alcanzó a cubrir deuda.
     */
    private function aplicarFIFO(int $clienteId, int $idLocal, float $monto, AbonoCredito $abono): float
    {
        return app(CreditoService::class)->aplicarFIFO($clienteId, $idLocal, $monto, $abono);
    }

    /**
     * Reutiliza el anticipo de la cuenta (cliente, local) o crea uno nuevo.
     * Un solo anticipo por cuenta (C3). monto_inicial = 0 siempre.
     */
    private function crearOSumarAnticipo(Cliente $cliente, int $idLocal, ?Caja $caja, float $monto): Credito
    {
        return app(CreditoService::class)->acreditarAnticipo((int) $cliente->id, $idLocal, $monto, $caja?->id);

    }

    public function bloquearCredito(Request $request, $id)
    {
        Gate::authorize('gestionar-creditos-avanzado'); // admin + encargado

        $request->validate([
            'motivo' => 'required|string|max:255',
        ]);

        try {
            $cliente = DB::transaction(function () use ($request, $id) {
                $cliente = Cliente::lockForUpdate()->findOrFail($id);
                $cliente->credito_bloqueado = true;
                $cliente->bloqueado_por = auth()->id();
                $cliente->bloqueado_en = now();
                $cliente->motivo_bloqueo = $request->motivo;
                $cliente->save();
                return $cliente;
            });

            $this->notificarBloqueoCredito($cliente, 'bloqueado');

            return back()->with('success', 'Crédito bloqueado correctamente.');
        } catch (\Exception $e) {
            return back()->with('error', 'Error al bloquear el crédito: ' . $e->getMessage());
        }
    }

    public function desbloquearCredito(Request $request, $id)
    {
        Gate::authorize('gestionar-creditos-avanzado'); // admin + encargado

        $request->validate([
            'motivo' => 'required|string|max:255',
        ]);

        try {
            $cliente = DB::transaction(function () use ($request, $id) {
                $cliente = Cliente::lockForUpdate()->findOrFail($id);
                $cliente->credito_bloqueado = false;
                $cliente->bloqueado_por = auth()->id();
                $cliente->bloqueado_en = now();
                $cliente->motivo_bloqueo = 'Desbloqueado: ' . $request->motivo;
                $cliente->save();
                return $cliente;
            });

            $this->notificarBloqueoCredito($cliente, 'desbloqueado');

            return back()->with('success', 'Crédito desbloqueado correctamente.');
        } catch (\Exception $e) {
            return back()->with('error', 'Error al desbloquear el crédito: ' . $e->getMessage());
        }
    }

    /**
     * Notifica a admin (todos) + encargados de los locales donde el cliente tiene deuda.
     */
    private function notificarBloqueoCredito(Cliente $cliente, string $accion): void
    {
        $localesConDeuda = Credito::where('id_cliente', $cliente->id)
            ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
            ->pluck('id_local')
            ->unique();

        $gerentes = User::whereIn('role', ['admin', 'encargado'])
            ->where(function ($q) use ($localesConDeuda) {
                $q->where('role', 'admin')
                  ->orWhereHas('locales', function ($q2) use ($localesConDeuda) {
                      $q2->whereIn('local.id', $localesConDeuda)
                         ->where('users_has_local.status', 'Activo');
                  });
            })
            ->get();

        $detalles = [
            'titulo'  => $accion === 'bloqueado' ? '🔒 Crédito Bloqueado' : '🔓 Crédito Desbloqueado',
            'mensaje' => "El crédito de {$cliente->nombre} fue {$accion}.",
            'url'     => route('creditos.show', $cliente->id),
            'icono'   => $accion === 'bloqueado' ? 'fas fa-lock text-danger' : 'fas fa-lock-open text-success',
        ];

        foreach ($gerentes as $gerente) {
            $gerente->notify(new AlertaSistemaNotification($detalles));
        }
    }

    public function resumenCliente(Request $request, $id)
    {
        Gate::authorize('ver-creditos');

        $cliente = Cliente::findOrFail($id);
        $user    = auth()->user();

        $limite = round((float) ($cliente->limite_credito ?? 0), 2);

        // Deuda global (todos los locales) — misma regla que registrarCreditoDirecto
        $deuda = round((float) Credito::where('id_cliente', $cliente->id)
            ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
            ->sum('saldo_pendiente'), 2);

        // Saldo a favor por local (solo anticipos con saldo)
        $favorQuery = Credito::where('id_cliente', $cliente->id)
            ->where('estado', 'anticipo')
            ->where('saldo_a_favor', '>', 0);

        if (!$user->esAdmin()) {
            $favorQuery->whereIn('id_local', $user->idsLocalesActivos());
        }

        $favorPorLocal = $favorQuery
            ->selectRaw('id_local, SUM(saldo_a_favor) as saldo')
            ->groupBy('id_local')
            ->pluck('saldo', 'id_local')
            ->map(fn ($v) => round((float) $v, 2));

        $idLocal = (int) $request->input('id_local', 0);
        if ($idLocal > 0 && !$user->esAdmin()
            && !in_array($idLocal, array_map('intval', $user->idsLocalesActivos()), true)) {
            return response()->json(['success' => false, 'error' => 'No tienes acceso a ese local.'], 403);
        }

        $saldoFavor = $idLocal > 0 ? (float) ($favorPorLocal[$idLocal] ?? 0) : 0.0;

        $deudaNeta  = max(0, round($deuda - $saldoFavor, 2));
        $disponible = max(0, round($limite - $deudaNeta, 2));

        return response()->json([
            'success' => true,
            'cliente' => [
                'id'                => $cliente->id,
                'nombre'            => $cliente->nombre,
                'identificacion'    => $cliente->identificacion,
                'limite_credito'    => $limite,
                'credito_bloqueado' => (bool) $cliente->credito_bloqueado,
                'motivo_bloqueo'    => $cliente->motivo_bloqueo,
            ],
            'deuda_total'      => $deuda,
            'saldo_favor'      => $saldoFavor,          // del local seleccionado
            'favor_por_local'  => $favorPorLocal,       // para mostrar desglose en el modal
            'deuda_neta'       => $deudaNeta,
            'disponible'       => $disponible,
        ]);
    }


    private function revertirDetallesYAnticipoDeAbono(AbonoCredito $abono): void
    {
        $ligadoAAnulado = AbonoDetalle::where('id_abono', $abono->id)
            ->whereHas('credito', fn ($q) => $q->where('estado', 'anulado'))
            ->exists();

        if ($ligadoAAnulado) {
            throw new \Exception(
                'No se puede anular ni editar este abono: parte de su monto se aplicó a un crédito que fue anulado y ese dinero ya fue reasignado.'
            );
        }

        $aplicadoACreditos = round((float) AbonoDetalle::where('id_abono', $abono->id)->sum('monto_aplicado_usd'), 2);
        $excedentePrevio = max(0.0, round((float) $abono->monto_total_usd - $aplicadoACreditos, 2));

        AbonoDetalle::where('id_abono', $abono->id)->delete();

        if ($excedentePrevio > 0) {
            app(CreditoService::class)->debitarAnticipo((int) $abono->id_cliente, (int) $abono->id_local, $excedentePrevio);
        }
    }

    private function recalcularCreditosCuenta(int $clienteId, int $idLocal): void
    {
        $servicio = app(CreditoService::class);

        $creditosAfectados = Credito::where('id_cliente', $clienteId)
            ->where('id_local', $idLocal)
            ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado', 'pagado'])
            ->whereDoesntHave('venta', fn ($q) => $q->where('estado', 'anulada'))
            ->lockForUpdate()
            ->get();

        foreach ($creditosAfectados as $credito) {
            $saldoReal = round($servicio->calcularSaldoReal($credito->id), 2);
            $credito->saldo_pendiente = max(0.0, $saldoReal);

            if ($credito->saldo_pendiente <= 0) {
                $credito->estado = 'pagado';
            } elseif ($credito->estado === 'pagado') {
                $credito->estado = ($credito->fecha_vencimiento && now()->startOfDay()->gt($credito->fecha_vencimiento))
                    ? 'vencido'
                    : 'pendiente';
            }

            $credito->save();
        }
    }

    private function validarVentanaEdicionEncargado(AbonoCredito $abono, $user): void
    {
        if ($user->esAdmin()) {
            return;
        }

        if ($user->hasRole(User::ROLE_ENCARGADO)) {
            $referenciaTiempo = $abono->registrado_en ?? $abono->created_at;
            if ($referenciaTiempo && Carbon::parse($referenciaTiempo)->diffInHours(now()) > 48) {
                throw new \Exception('El encargado solo puede editar abonos dentro de las primeras 48 horas.');
            }
        }
    }
}