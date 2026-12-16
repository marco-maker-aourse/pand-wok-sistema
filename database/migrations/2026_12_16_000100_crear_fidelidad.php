<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programa de puntos: 1 sol pagado = 1 punto para clientes identificados (DNI/RUC).
 *
 * - catalogos.clientes.puntos guarda el saldo vigente (nunca negativo).
 * - restaurante.movimientos_puntos es el historial: cada venta suma una sola vez
 *   (índice único por venta) y cada canje deja constancia de quién lo entregó.
 * - restaurante.premios es lo que el administrador publica para canjear.
 * - Permiso nuevo: fidelidad.gestionar (publicar premios), para administración.
 *   El canje en caja usa ventas.registrar.
 *
 * Solo agrega objetos nuevos; reversible.
 */
return new class extends Migration
{
    private const PERMISOS = [
        ['codigo' => 'fidelidad.gestionar', 'nombre' => 'Publicar premios del programa de puntos', 'modulo' => 'restaurante'],
    ];

    public function up(): void
    {
        Schema::table('catalogos.clientes', function (Blueprint $table): void {
            $table->integer('puntos')->default(0);
        });
        DB::statement('ALTER TABLE catalogos.clientes ADD CONSTRAINT clientes_puntos_check CHECK (puntos >= 0)');

        Schema::create('restaurante.premios', function (Blueprint $table): void {
            $table->bigIncrements('id_premio');
            $table->string('nombre', 120);
            $table->string('descripcion', 255)->nullable();
            $table->integer('puntos');
            // null = sin límite; si tiene número, cada canje descuenta uno.
            $table->integer('stock')->nullable();
            $table->boolean('estado')->default(true);
            $table->smallInteger('orden')->default(0);
            $table->timestampsTz();
            $table->index(['estado', 'puntos'], 'premios_estado_idx');
        });
        DB::statement('ALTER TABLE restaurante.premios ADD CONSTRAINT premios_puntos_check CHECK (puntos > 0)');
        DB::statement('ALTER TABLE restaurante.premios ADD CONSTRAINT premios_stock_check CHECK (stock IS NULL OR stock >= 0)');

        Schema::create('restaurante.movimientos_puntos', function (Blueprint $table): void {
            $table->bigIncrements('id_movimiento');
            $table->foreignId('id_cliente')->constrained('catalogos.clientes', 'id_cliente');
            $table->string('tipo', 15);
            // Positivo al acumular, negativo al canjear.
            $table->integer('puntos');
            $table->integer('saldo_resultante');
            $table->foreignId('id_venta')->nullable()->constrained('operaciones.ventas', 'id_venta');
            $table->foreignId('id_premio')->nullable()->constrained('restaurante.premios', 'id_premio');
            $table->foreignId('id_usuario')->nullable()->constrained('seguridad.usuarios', 'id_usuario')->nullOnDelete();
            $table->foreignId('id_sucursal')->nullable()->constrained('configuracion.sucursales', 'id_sucursal')->nullOnDelete();
            $table->string('descripcion', 255);
            $table->timestampTz('ocurrido_en')->useCurrent();
            $table->index(['id_cliente', 'ocurrido_en'], 'movimientos_puntos_cliente_idx');
        });
        DB::statement("ALTER TABLE restaurante.movimientos_puntos ADD CONSTRAINT movimientos_puntos_tipo_check CHECK (tipo IN ('ACUMULA', 'CANJE', 'AJUSTE'))");
        // Una venta suma puntos una sola vez, aunque el cobro se reintente.
        DB::statement("CREATE UNIQUE INDEX movimientos_puntos_venta_unique ON restaurante.movimientos_puntos (id_venta) WHERE tipo = 'ACUMULA'");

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

        Schema::dropIfExists('restaurante.movimientos_puntos');
        Schema::dropIfExists('restaurante.premios');
        DB::statement('ALTER TABLE catalogos.clientes DROP CONSTRAINT IF EXISTS clientes_puntos_check');
        Schema::table('catalogos.clientes', function (Blueprint $table): void {
            $table->dropColumn('puntos');
        });
    }
};
