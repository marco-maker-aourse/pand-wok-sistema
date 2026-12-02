<?php

namespace App\Models\Concerns;

use App\Models\Auditoria;
use App\Services\Seguridad\RegistrarAuditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra en auditoría las altas, cambios y bajas de un modelo, con el antes y el después
 * de cada campo. Cada modelo puede definir:
 * - AUDITORIA_ENTIDAD: nombre legible ("Producto", "Usuario").
 * - etiquetaAuditoria(): cómo se nombra el registro en el historial (por defecto, su nombre).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $modelo): void {
            app(RegistrarAuditoria::class)->registrar(Auditoria::CREAR, $modelo->entidadAuditoria(), $modelo->getKey(),
                "Creó {$modelo->etiquetaCompleta()}", RegistrarAuditoria::diferencias([], $modelo->getAttributes()));
        });

        static::updated(function (Model $modelo): void {
            // Campos operativos del modelo (p. ej. la mesa ocupada o libre) no son "cambios".
            $ignorar = array_flip(defined($modelo::class.'::AUDITORIA_IGNORAR') ? $modelo::AUDITORIA_IGNORAR : []);
            $despues = array_diff_key($modelo->getChanges(), $ignorar);
            $antes = array_intersect_key($modelo->getOriginal(), $despues);
            $cambios = RegistrarAuditoria::diferencias($antes, $despues);
            if ($cambios === null) {
                return;
            }
            // Desactivar es la "baja" habitual del sistema: se nombra así en el historial.
            $campoActivo = array_key_exists('activo', $cambios) ? 'activo' : 'estado';
            $desactivo = array_key_exists($campoActivo, $cambios) && $modelo->getAttribute($campoActivo) === false;
            $reactivo = array_key_exists($campoActivo, $cambios) && $modelo->getAttribute($campoActivo) === true && count($cambios) === 1;
            app(RegistrarAuditoria::class)->registrar(Auditoria::ACTUALIZAR, $modelo->entidadAuditoria(), $modelo->getKey(),
                ($desactivo ? 'Desactivó ' : ($reactivo ? 'Reactivó ' : 'Modificó ')).$modelo->etiquetaCompleta(), $cambios);
        });

        static::deleted(function (Model $modelo): void {
            app(RegistrarAuditoria::class)->registrar(Auditoria::ELIMINAR, $modelo->entidadAuditoria(), $modelo->getKey(),
                "Eliminó {$modelo->etiquetaCompleta()}", RegistrarAuditoria::diferencias($modelo->getOriginal(), []));
        });
    }

    public function entidadAuditoria(): string
    {
        return defined(static::class.'::AUDITORIA_ENTIDAD') ? static::AUDITORIA_ENTIDAD : class_basename($this);
    }

    public function etiquetaAuditoria(): ?string
    {
        foreach (['nombre', 'nombres', 'nombre_razon_social', 'descripcion', 'codigo', 'razon_social'] as $campo) {
            if (filled($this->getAttribute($campo))) {
                return (string) $this->getAttribute($campo);
            }
        }

        return null;
    }

    private function etiquetaCompleta(): string
    {
        $etiqueta = $this->etiquetaAuditoria();

        return mb_strtolower($this->entidadAuditoria()).($etiqueta ? " «{$etiqueta}»" : " #{$this->getKey()}");
    }
}
