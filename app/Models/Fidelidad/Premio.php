<?php

namespace App\Models\Fidelidad;

use Illuminate\Database\Eloquent\Model;

/** Premio que el administrador publica para canjear con puntos. */
class Premio extends Model
{
    use \App\Models\Concerns\Auditable;

    public const AUDITORIA_ENTIDAD = 'Premio';

    protected $table = 'restaurante.premios';
    protected $primaryKey = 'id_premio';

    protected $fillable = ['nombre', 'descripcion', 'puntos', 'stock', 'estado', 'orden', 'imagen_path'];

    protected $casts = [
        'puntos' => 'integer',
        'stock' => 'integer',
        'estado' => 'boolean',
        'orden' => 'integer',
    ];

    public function disponible(): bool
    {
        return $this->estado && ($this->stock === null || $this->stock > 0);
    }
}
