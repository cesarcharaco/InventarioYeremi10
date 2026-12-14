<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsumoFoto extends Model
{
    protected $table = 'insumo_fotos';

    protected $fillable = [
        'insumo_id',
        'ruta',
        'titulo',
        'es_principal'
    ];

    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumos::class, 'insumo_id');
    }

    public function getThumbAttribute(): string
    {
        $base = pathinfo(basename($this->ruta), PATHINFO_FILENAME);
        foreach (['albumes/thumbs/' . $base . '.webp', 'albumes/thumbs/' . basename($this->ruta)] as $rel) {
            if (file_exists(public_path($rel))) {
                return asset($rel);
            }
        }
        return asset($this->ruta);
    }

    public function getLargeAttribute(): string
    {
        $base = pathinfo(basename($this->ruta), PATHINFO_FILENAME);
        $rel  = 'albumes/large/' . $base . '.webp';
        return file_exists(public_path($rel)) ? asset($rel) : asset($this->ruta);
    }
}