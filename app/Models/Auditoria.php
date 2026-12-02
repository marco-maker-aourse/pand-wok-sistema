<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de auditoría (solo lectura desde la aplicación; se escribe con RegistrarAuditoria).
 * La base de datos impide modificarlo o borrarlo.
 */
class Auditoria extends Model
{
    public const CREAR = 'CREAR';
    public const ACTUALIZAR = 'ACTUALIZAR';
    public const ELIMINAR = 'ELIMINAR';
    public const INICIO_SESION = 'INICIO_SESION';
    public const CIERRE_SESION = 'CIERRE_SESION';
    public const ACCESO_FALLIDO = 'ACCESO_FALLIDO';
    public const SESION_CERRADA = 'SESION_CERRADA';
    public const PERMISOS = 'PERMISOS';

    public const ACCIONES = [self::CREAR, self::ACTUALIZAR, self::ELIMINAR, self::INICIO_SESION, self::CIERRE_SESION, self::ACCESO_FALLIDO, self::SESION_CERRADA, self::PERMISOS];

    protected $table = 'seguridad.auditoria';

    protected $primaryKey = 'id_auditoria';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['ocurrido_en' => 'datetime', 'cambios' => 'array'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id_usuario');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'id_sucursal', 'id_sucursal');
    }
}
