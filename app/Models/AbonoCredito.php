<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AbonoCredito extends Model
{
    use HasFactory;

    protected $table = 'abonos_credito';

    protected $fillable = [
        'id_cliente',
        'id_user',
        'id_caja',
        'id_local',
        'monto_total_usd',
        'pago_usd_efectivo',
        'pago_bs_efectivo',
        'pago_punto_bs',
        'pago_pagomovil_bs',
        'detalles',
        'estado',
        'registrado_en',
        'created_at',
        'updated_at',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'id_caja');
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class, 'id_local');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(AbonoDetalle::class, 'id_abono');
    }

    /**
     * Indica si el abono es "interno" (cruce de saldo a favor):
     * desglose de pagos en 0 (D15/N1).
     */
    public function esInterno(): bool
    {
        return ($this->pago_usd_efectivo ?? 0) == 0
            && ($this->pago_bs_efectivo ?? 0) == 0
            && ($this->pago_punto_bs ?? 0) == 0
            && ($this->pago_pagomovil_bs ?? 0) == 0;
    }
}