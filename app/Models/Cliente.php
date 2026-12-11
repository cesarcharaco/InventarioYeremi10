<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;


class Cliente extends Model
{
    use HasFactory;//, SoftDeletes;

    // Nombre de la tabla
    protected $table = 'clientes';

    /**
     * Atributos que se pueden asignar masivamente.
     */
    protected $fillable = [
        'identificacion',
        'nombre',
        'alias',
        'telefono',
        'direccion',
        'limite_credito',
        'id_local',
        'activo',
        'saldo_a_favor',
        'credito_bloqueado', 
        'bloqueado_por', 
        'bloqueado_en', 
        'motivo_bloqueo',
        'user_id'
    ];

    /**
     * Atributos que deben ser convertidos a tipos nativos.
     */
    protected $casts = [
        'limite_credito' => 'decimal:2',
        'credito_bloqueado' => 'boolean',
        'bloqueado_en' => 'datetime',
    ];

    // --- RELACIONES ---

    /**
     * Obtiene el local donde fue registrado el cliente.
     */
    public function local()
    {
        // Según tu SQL, la tabla se llama 'local' y la FK en clientes será 'id_local'
        return $this->belongsTo(Local::class, 'id_local');
    }

    /**
     * Obtiene todos los créditos asociados al cliente.
     * (Esta relación la usaremos cuando creemos el modelo Credito)
     */
    public function creditos()
    {
        return $this->hasMany(Credito::class, 'id_cliente');
    }

    // --- SCOPES (Para búsquedas rápidas) ---

    public function scopeActivos($query)
    {
        return $query->where('activo', 'activo');
    }

    public function scopeByIdentificacion($query, $id)
    {
        return $query->where('identificacion', 'LIKE', "%$id%");
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
