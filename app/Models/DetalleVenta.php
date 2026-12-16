<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleVenta extends Model
{
    protected $table = 'detalle_ventas';

    protected $fillable = [
        'id_venta',
        'id_insumo',
        'cantidad',
        'precio_unitario',
        'precio_base_usd',
        'subtotal',
        'promocion_regla_id',
        'porcentaje_descuento_aplicado',
        'ajuste_precio_id',
    ];

    // Relación con la venta cabecera
    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'id_venta');
    }

    // Relación con el producto/insumo
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumos::class, 'id_insumo');
    }

    public function promocionRegla(): BelongsTo
    {
        return $this->belongsTo(PromocionRegla::class, 'promocion_regla_id');
    }

    // Ajuste de precio que estaba vigente al momento de la venta
    public function ajustePrecio(): BelongsTo
    {
        return $this->belongsTo(InsumoAjustePrecio::class, 'ajuste_precio_id');
    }
}