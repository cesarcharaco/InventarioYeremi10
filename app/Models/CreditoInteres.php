<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditoInteres extends Model
{
    protected $table = 'credito_intereses';

    protected $fillable = [
        'id_credito',
        'id_local',
        'id_user',
        'porcentaje',
        'monto_interes',
        'saldo_anterior',
        'saldo_nuevo',
        'observacion',
        'aplicado_en',
        'estado',
    ];

    protected $casts = [
        'aplicado_en' => 'datetime',
    ];

    public $timestamps = false;

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class, 'id_credito');
    }

    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class, 'id_local');
    }

    public function administrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function getMontoInteresFormateadoAttribute()
    {
        return '$' . number_format($this->monto_interes, 2);
    }

    public function esConsistente()
    {
        return abs(($this->saldo_anterior + $this->monto_interes) - $this->saldo_nuevo) < 0.01;
    }

    public function scopeEnMes($query, $mes, $año)
    {
        return $query->whereMonth('aplicado_en', $mes)
                     ->whereYear('aplicado_en', $año);
    }
}