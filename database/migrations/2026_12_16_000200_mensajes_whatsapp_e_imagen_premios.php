<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Plantillas de los mensajes de WhatsApp (comprobante y club de puntos), editables
 *   en Datos Generales. Vacías = se usa el texto por defecto del sistema.
 * - Foto opcional de cada premio (ya reducida y comprimida al subirla).
 *
 * Solo agrega columnas opcionales; reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracion.empresa', function (Blueprint $table): void {
            $table->text('mensaje_whatsapp_comprobante')->nullable();
            $table->text('mensaje_whatsapp_puntos')->nullable();
        });

        Schema::table('restaurante.premios', function (Blueprint $table): void {
            $table->string('imagen_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('restaurante.premios', function (Blueprint $table): void {
            $table->dropColumn('imagen_path');
        });

        Schema::table('configuracion.empresa', function (Blueprint $table): void {
            $table->dropColumn(['mensaje_whatsapp_comprobante', 'mensaje_whatsapp_puntos']);
        });
    }
};
