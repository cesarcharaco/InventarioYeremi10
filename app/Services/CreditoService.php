<?php

namespace App\Services;

use App\Models\Credito;
use App\Models\Cliente;
use App\Models\CreditoInteres;
use App\Models\AbonoCredito;
use App\Models\AbonoDetalle;
use App\Models\CajaMovimiento;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreditoService
{
    /**
     * Recalcula el saldo pendiente real del crédito basado en el histórico.
     */
    public function calcularSaldoReal(int $creditoId): float
    {
        $credito = Credito::select('monto_inicial')->findOrFail($creditoId);

        $totalIntereses = CreditoInteres::where('id_credito', $creditoId)
            ->where('estado', 'aplicado')
            ->sum('monto_interes');

        $totalAbonos = AbonoDetalle::where('id_credito', $creditoId)
            ->whereHas('abono', function ($query) {
                $query->where('estado', 'Realizado');
            })
            ->sum('monto_aplicado_usd');

        return round(($credito->monto_inicial + $totalIntereses) - $totalAbonos, 2);
    }

    /**
     * Anula una indexación y recalcula el saldo.
     * Si el saldo queda negativo, el excedente pasa a un ANTICIPO
     * (crédito con estado 'anticipo'), no queda como saldo_a_favor
     * en un crédito pagado (decisión A1 de la adenda 5).
     */
    public function anularIndexacion(int $interesId, string $observacion): array
    {
        return DB::transaction(function () use ($interesId, $observacion) {
            $interes = CreditoInteres::lockForUpdate()->findOrFail($interesId);
            $credito = Credito::lockForUpdate()->findOrFail($interes->id_credito);
            Cliente::lockForUpdate()->findOrFail($credito->id_cliente);

            // Gate y control de local (C17/C48)
            Gate::authorize('anular-interes');
            $user = auth()->user();
            if (!$user->esAdmin() && !in_array((int) $credito->id_local, $user->idsLocalesActivos(), true)) {
                throw new \Exception('No tienes acceso al local de este crédito.');
            }

            if ($interes->estado === 'anulado') {
                throw new \Exception("Esta indexación ya fue anulada.");
            }

            $interes->update([
                'estado' => 'anulado',
                'observacion' => $interes->observacion . " | ANULADO: " . $observacion
            ]);

            $nuevoSaldo = $this->calcularSaldoReal($credito->id);

            if ($nuevoSaldo < 0) {
                $excedente = abs($nuevoSaldo);

                // El crédito queda pagado y limpio
                $credito->saldo_pendiente = 0;
                $credito->saldo_a_favor = 0;
                $credito->estado = 'pagado';
                $credito->save();

                // Caja de referencia: la de la venta de origen (ventas.id_caja es NOT NULL)
                $idCajaRef = optional($credito->venta)->id_caja;

                $this->acreditarAnticipo(
                    (int) $credito->id_cliente,
                    (int) $credito->id_local,
                    $excedente,
                    $idCajaRef ? (int) $idCajaRef : null
                );
            } else {
                $credito->saldo_pendiente = $nuevoSaldo;

                if ($nuevoSaldo <= 0) {
                    $credito->estado = 'pagado';
                } elseif ($credito->estado === 'pagado') {
                    $credito->estado = ($credito->fecha_vencimiento && now()->startOfDay()->gt($credito->fecha_vencimiento))
                        ? 'vencido'
                        : 'pendiente';
                }

                $credito->save();
            }

            return [
                'success' => true,
                'nuevo_saldo' => $credito->saldo_pendiente,
                'saldo_a_favor' => $credito->saldo_a_favor,
            ];
        });
    }

    /**
     * Procesa la aplicación o reembolso del saldo a favor de un cliente.
     * REEMBOLSOS DIFERIDOS (C45/C53): este método no se usa por ahora.
     */
    public function procesarGestionSaldo(int $creditoId, string $accion, array $datos): array
    {
        return DB::transaction(function () use ($creditoId, $accion, $datos) {
            if (!in_array($accion, ['aplicar', 'reembolso'], true)) {
                throw new \Exception('Acción no válida.');
            }

            $credito = Credito::lockForUpdate()->findOrFail($creditoId);
            $monto   = round((float) $credito->saldo_a_favor, 2);

            if ($monto <= 0) {
                return ['status' => 'error', 'success' => false, 'message' => 'No hay saldo disponible'];
            }

            $idCaja = $this->validarCajaOperable($datos['id_caja'] ?? null);

            if ($accion === 'aplicar') {
                $abonoCabecera = AbonoCredito::create([
                    'id_cliente'        => $credito->id_cliente,
                    'id_user'           => auth()->id(),
                    'id_caja'           => $idCaja,
                    'id_local'          => $credito->id_local,
                    'monto_total_usd'   => $monto,
                    'pago_usd_efectivo' => 0.00,
                    'pago_bs_efectivo'  => 0.00,
                    'pago_punto_bs'     => 0.00,
                    'pago_pagomovil_bs' => 0.00,
                    'detalles'          => 'Aplicación de saldo a favor: ' . ($datos['observacion'] ?? 'N/A'),
                    'estado'            => 'Realizado',
                ]);

                AbonoDetalle::create([
                    'id_abono'           => $abonoCabecera->id,
                    'id_credito'         => $credito->id,
                    'monto_aplicado_usd' => $monto,
                ]);

                $credito->saldo_pendiente = max(0, round($credito->saldo_pendiente - $monto, 2));
                if ($credito->saldo_pendiente <= 0) {
                    $credito->estado = 'pagado';
                }
            } else { // reembolso
                $forma = (string) ($datos['forma_salida'] ?? 'Efectivo USD');
                $esBs  = stripos($forma, 'bs') !== false;

                CajaMovimiento::create([
                    'id_caja'      => $idCaja,
                    'id_user'      => auth()->id(),
                    'id_credito'   => $credito->id,
                    'tipo'         => 'egreso',
                    'categoria'    => 'reembolso_saldo',
                    'efectivo_usd' => $esBs ? 0 : $monto,
                    'efectivo_bs'  => $esBs ? round($monto * (float) bcv_rate('USD'), 2) : 0,
                    'observacion'  => ($datos['referencia'] ?? 'Reembolso de saldo a favor') . ' (' . $forma . ')',
                ]);

                if ($credito->estado === 'anticipo') {
                    $credito->saldo_pendiente = 0;
                    $credito->estado = 'pagado';

                    $cliente = Cliente::lockForUpdate()->find($credito->id_cliente);
                    if ($cliente) {
                        $descontar = min((float) $cliente->saldo_a_favor, $monto);
                        if ($descontar > 0) {
                            $cliente->decrement('saldo_a_favor', $descontar);
                        }
                    }
                }
            }

            $credito->saldo_a_favor = 0;
            $credito->save();

            return ['status' => 'success', 'success' => true, 'message' => 'Operación realizada correctamente.'];
        });
    }

    private function validarCajaOperable($idCaja): int
    {
        if (!$idCaja) {
            throw new \Exception('No se indicó una caja para registrar la operación.');
        }

        $caja = DB::table('cajas')->where('id', $idCaja)->lockForUpdate()->first();

        if (!$caja) {
            throw new \Exception('No existe la caja indicada.');
        }

        $estado = strtolower(trim((string) ($caja->estado ?? '')));
        if ($estado !== 'abierta' || !empty($caja->fecha_cierre)) {
            throw new \Exception('La caja indicada no está abierta.');
        }

        $user = auth()->user();
        if (!$user->esAdmin() && !in_array((int) $caja->id_local, $user->idsLocalesActivos(), true)) {
            throw new \Exception('No tienes acceso al local de esta caja.');
        }

        return (int) $caja->id;
    }

    public function acreditarAnticipo(int $idCliente, int $idLocal, float $monto, ?int $idCaja = null): Credito
    {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            throw new \Exception('El monto del anticipo debe ser mayor a cero.');
        }

        $anticipo = Credito::where('id_cliente', $idCliente)
            ->where('id_local', $idLocal)
            ->where('estado', 'anticipo')
            ->lockForUpdate()
            ->first();

        if ($anticipo) {
            $anticipo->saldo_a_favor   = round((float) $anticipo->saldo_a_favor + $monto, 2);
            $anticipo->saldo_pendiente = 0.00;
            $anticipo->save();
            $this->sincronizarSaldoAFavorCliente($idCliente);
            return $anticipo;
        }

        // ventas.id_caja es NOT NULL: se necesita una caja de referencia solo al crear el anticipo
        $idCaja = $idCaja ?? DB::table('cajas')
            ->where('id_local', $idLocal)
            ->whereRaw("LOWER(TRIM(estado)) = 'abierta'")
            ->whereNull('fecha_cierre')
            ->orderByDesc('id')
            ->value('id');

        if (!$idCaja) {
            throw new \Exception('No hay una caja de referencia para registrar el anticipo.');
        }

        $venta = Venta::create([
            'codigo_factura'     => 'ANT-' . strtoupper(uniqid()),
            'id_cliente'         => $idCliente,
            'id_user'            => auth()->id(),
            'id_local'           => $idLocal,
            'id_caja'            => $idCaja,
            'pago_usd_efectivo'  => 0,
            'pago_bs_efectivo'   => 0,
            'monto_credito_usd'  => 0,
            'total_usd'          => 0,
            'estado'             => 'completada',
        ]);

        $credito = Credito::create([
            'id_venta'           => $venta->id,
            'id_cliente'         => $idCliente,
            'id_local'           => $idLocal,
            'monto_inicial'      => 0.00,
            'saldo_pendiente'    => 0.00,
            'saldo_a_favor'      => $monto,
            'fecha_vencimiento'  => now()->addDays(15),
            'estado'             => 'anticipo',
            'tasa_cambio_origen' => bcv_rate('USD'),
        ]);

        $this->sincronizarSaldoAFavorCliente($idCliente);

        return $credito;
    }

    public function debitarAnticipo(int $idCliente, int $idLocal, float $monto): void
    {
        $monto = round($monto, 2);
        if ($monto <= 0) {
            return;
        }

        $anticipo = Credito::where('id_cliente', $idCliente)
            ->where('id_local', $idLocal)
            ->where('estado', 'anticipo')
            ->lockForUpdate()
            ->first();

        $disponible = $anticipo ? round((float) $anticipo->saldo_a_favor, 2) : 0.0;

        if ($disponible + 0.005 < $monto) {
            throw new \Exception(
                'No se puede revertir: el saldo a favor generado por esta operación ya fue utilizado '
                . '(disponible: ' . number_format($disponible, 2) . ', requerido: ' . number_format($monto, 2) . ').'
            );
        }

        $nuevo = round($disponible - $monto, 2);
        $anticipo->saldo_a_favor   = $nuevo;
        $anticipo->saldo_pendiente = 0.00;
        if ($nuevo <= 0) {
            $anticipo->saldo_a_favor = 0.00;
            $anticipo->estado = 'pagado';
        }
        $anticipo->save();
        $this->sincronizarSaldoAFavorCliente($idCliente);
    }

    public function aplicarFIFO(int $clienteId, int $idLocal, float $monto, AbonoCredito $abono): float
    {
        $creditos = Credito::where('id_cliente', $clienteId)
            ->where('id_local', $idLocal)
            ->whereIn('estado', ['pendiente', 'vencido', 'revalorizado'])
            ->where('saldo_pendiente', '>', 0)
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $restante = round($monto, 2);

        foreach ($creditos as $credito) {
            if ($restante <= 0) {
                break;
            }

            $aplicar = round(min($restante, (float) $credito->saldo_pendiente), 2);

            AbonoDetalle::create([
                'id_abono'           => $abono->id,
                'id_credito'         => $credito->id,
                'monto_aplicado_usd' => $aplicar,
                'created_at'         => $abono->created_at,
                'updated_at'         => now(),
            ]);

            $credito->saldo_pendiente = max(0.0, round((float) $credito->saldo_pendiente - $aplicar, 2));
            if ($credito->saldo_pendiente <= 0) {
                $credito->estado = 'pagado';
            }
            $credito->save();

            $restante = round($restante - $aplicar, 2);
        }

        return max(0.0, $restante);
    }

    private function sincronizarSaldoAFavorCliente(int $idCliente): void
    {
        Cliente::where('id', $idCliente)->update([
            'saldo_a_favor' => round((float) Credito::where('id_cliente', $idCliente)
                ->where('estado', 'anticipo')->sum('saldo_a_favor'), 2),
            'updated_at'    => now(),
        ]);
    }
}