<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Credito extends Model
{
    protected $table = 'creditos';

    protected $fillable = [
        'id_venta',
        'id_cliente',
        'id_local',
        'monto_inicial',
        'saldo_pendiente',
        'fecha_vencimiento',
        'estado',
        'saldo_a_favor',
        'ultima_revalorizacion',
        'tasa_cambio_origen',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'fecha_vencimiento' => 'date',
        'ultima_revalorizacion' => 'datetime',
    ];

    // --- RELACIONES ---

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'id_venta');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class, 'id_local');
    }

    public function abonos()
    {
        return $this->belongsToMany(AbonoCredito::class, 'abono_detalles', 'id_credito', 'id_abono')
                    ->withPivot('monto_aplicado_usd');
    }

    public function intereses(): HasMany
    {
        return $this->hasMany(CreditoInteres::class, 'id_credito');
    }

    public function egresosRelacionados(): HasMany
    {
        return $this->hasMany(CajaMovimiento::class, 'id_credito');
    }

    // --- ATRIBUTOS DE AYUDA ---

    public function getMontoPagadoAttribute()
    {
        return $this->monto_inicial - $this->saldo_pendiente;
    }

    public function getTotalInteresesAttribute()
    {
        return $this->intereses()->where('estado', 'aplicado')->sum('monto_interes');
    }

    public function getMontoTotalActualizadoAttribute()
    {
        return $this->monto_inicial + $this->total_intereses;
    }

    // --- SCOPE POR CUENTA (cliente, local) ---

    /**
     * Filtra créditos por uno o varios locales (C1).
     * Uso: Credito::deLocales([3]) o Credito::deLocales([3,5])
     */
    public function scopeDeLocales($query, array $locales)
    {
        return $query->whereIn('id_local', $locales);
    }
}