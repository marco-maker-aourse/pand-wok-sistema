<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Auditoría: quién hizo qué cambio, cuándo y desde dónde.
 *
 * - seguridad.auditoria es de solo inserción: un disparador rechaza UPDATE y DELETE, así nadie
 *   (ni la propia aplicación) puede alterar o borrar el historial.
 * - Se guarda una copia del nombre del usuario: el registro se entiende aunque el usuario se
 *   desactive o se borre (id_usuario queda en NULL, la fila permanece).
 * - Los usuarios activos no necesitan tabla: salen de la tabla `sessions` de Laravel.
 * - Permisos nuevos: auditoria.ver y sesiones.cerrar, asignados a los roles de administración.
 *
 * Solo agrega objetos nuevos; reversible.
 */
return new class extends Migration
{
    private const PERMISOS = [
        ['codigo' => 'auditoria.ver', 'nombre' => 'Ver auditoría y usuarios conectados', 'modulo' => 'seguridad'],
        ['codigo' => 'sesiones.cerrar', 'nombre' => 'Cerrar la sesión de otros usuarios', 'modulo' => 'seguridad'],
    ];

    public function up(): void
    {
        Schema::create('seguridad.auditoria', function (Blueprint $table): void {
            $table->bigIncrements('id_auditoria');
            $table->timestampTz('ocurrido_en')->useCurrent();
            $table->foreignId('id_usuario')->nullable()->constrained('seguridad.usuarios', 'id_usuario')->nullOnDelete();
            $table->string('nombre_usuario', 150)->nullable();
            $table->foreignId('id_sucursal')->nullable()->constrained('configuracion.sucursales', 'id_sucursal')->nullOnDelete();
            $table->string('accion', 30);
            $table->string('entidad', 60);
            $table->string('id_entidad', 64)->nullable();
            $table->string('descripcion', 255);
            // {campo: {antes, despues}}; los datos sensibles se guardan como "[oculto]".
            $table->jsonb('cambios')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('dispositivo', 160)->nullable();
            $table->string('ruta', 160)->nullable();

            $table->index('ocurrido_en', 'auditoria_ocurrido_idx');
            $table->index(['id_usuario', 'ocurrido_en'], 'auditoria_usuario_idx');
            $table->index(['entidad', 'id_entidad'], 'auditoria_entidad_idx');
            $table->index(['accion', 'ocurrido_en'], 'auditoria_accion_idx');
        });
        DB::statement("ALTER TABLE seguridad.auditoria ADD CONSTRAINT auditoria_accion_check CHECK (accion IN (
            'CREAR', 'ACTUALIZAR', 'ELIMINAR', 'INICIO_SESION', 'CIERRE_SESION', 'ACCESO_FALLIDO', 'SESION_CERRADA', 'PERMISOS'))");

        // Solo inserción: el historial no se edita ni se borra.
        // EXECUTE PROCEDURE (no EXECUTE FUNCTION) para funcionar también en PostgreSQL 10.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION seguridad.auditoria_inmutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'El historial de auditoría no se puede modificar ni eliminar.';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER auditoria_inmutable
                BEFORE UPDATE OR DELETE ON seguridad.auditoria
                FOR EACH ROW EXECUTE PROCEDURE seguridad.auditoria_inmutable();
        SQL);

        foreach (self::PERMISOS as $permiso) {
            if (! DB::table('seguridad.permisos')->where('codigo', $permiso['codigo'])->exists()) {
                DB::table('seguridad.permisos')->insert([...$permiso, 'estado' => true]);
            }
        }
        $permisos = DB::table('seguridad.permisos')->whereIn('codigo', array_column(self::PERMISOS, 'codigo'))->pluck('id_permiso');
        foreach (DB::table('seguridad.roles')->whereIn('nombre', ['Administrador General', 'Administrador'])->pluck('id_rol') as $rol) {
            foreach ($permisos as $permiso) {
                $existe = DB::table('seguridad.rol_permisos')->where(['id_rol' => $rol, 'id_permiso' => $permiso])->exists();
                if (! $existe) {
                    DB::table('seguridad.rol_permisos')->insert(['id_rol' => $rol, 'id_permiso' => $permiso]);
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('seguridad.permisos')->whereIn('codigo', array_column(self::PERMISOS, 'codigo'))->pluck('id_permiso');
        DB::table('seguridad.rol_permisos')->whereIn('id_permiso', $ids)->delete();
        DB::table('seguridad.permisos')->whereIn('id_permiso', $ids)->delete();

        DB::unprepared('DROP TRIGGER IF EXISTS auditoria_inmutable ON seguridad.auditoria; DROP FUNCTION IF EXISTS seguridad.auditoria_inmutable();');
        Schema::dropIfExists('seguridad.auditoria');
    }
};
