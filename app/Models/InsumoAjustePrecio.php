<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsumoAjustePrecio extends Model
{
    protected $table = 'insumo_ajustes_precio';

    protected $fillable = ['insumo_id', 'tipo', 'valor', 'activo', 'motivo', 'id_user'];

    protected $casts = [
        'valor'  => 'decimal:2',
        'activo' => 'boolean',
    ];

    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumos::class, 'insumo_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function scopeActivo($query)
    {
        return $query->where('activo', true);
    }
}