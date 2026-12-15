<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandingCarousel extends Model
{
    protected $table = 'landing_carousel';

    protected $fillable = ['insumo_id', 'foto_id', 'titulo', 'subtitulo', 'orden', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumos::class, 'insumo_id');
    }

    public function foto(): BelongsTo
    {
        return $this->belongsTo(InsumoFoto::class, 'foto_id');
    }

    public function getImagenAttribute(): string
    {
        if ($this->foto) {
            return $this->foto->large;
        }
        $principal = $this->insumo?->fotos?->first();
        return $principal ? $principal->large : asset('images/logo_reporte22.png');
    }
}