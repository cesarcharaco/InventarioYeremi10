<?php

namespace App\Services;


class PrecioService
{
    public static function lista(float $base, ?string $tipo, $valor): float
    {
        $valor = (float) $valor;
        $ajustado = match ($tipo) {
            'porcentaje'   => $base * (1 + $valor / 100),
            'monto'        => $base + $valor,
            'precio_final' => $valor,
            default        => $base,
        };
        return round(max($base, $ajustado), 2);
    }
}