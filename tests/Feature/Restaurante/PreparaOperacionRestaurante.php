<?php

namespace Tests\Feature\Restaurante;

use App\Models\Kardex;
use Illuminate\Support\Facades\DB;

/**
 * Base de operación completa: la del restaurante más seguridad, caja, comprobantes,
 * pagos, ventas y Kardex. Usuarios: 10 Administrador General, 20 Cajero, 30 Mozo.
 * Cliente 1 = público general (00000000); cliente 2 con RUC.
 */
trait PreparaOperacionRestaurante
{
    use PreparaBaseRestaurante;

    protected function prepararOperacionRestaurante(): void
    {
        $this->prepararBaseRestaurante();
        Kardex::olvidarEsquema();
        DB::statement("ATTACH DATABASE ':memory:' AS seguridad");
        DB::statement('CREATE TABLE seguridad.roles (id_rol INTEGER PRIMARY KEY, nombre TEXT, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE seguridad.usuarios (id_usuario INTEGER PRIMARY KEY, id_rol INTEGER, id_sucursal INTEGER, nombres TEXT, email TEXT, password TEXT, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE seguridad.permisos (id_permiso INTEGER PRIMARY KEY, codigo TEXT, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE seguridad.rol_permisos (id_rol INTEGER, id_permiso INTEGER)');
        DB::statement('CREATE TABLE seguridad.usuario_sucursales (id_usuario INTEGER, id_sucursal INTEGER)');
        DB::statement('ALTER TABLE configuracion.sucursales ADD COLUMN codigo_establecimiento TEXT');
        DB::statement('CREATE TABLE catalogos.clientes (id_cliente INTEGER PRIMARY KEY, id_tipo_documento INTEGER, nombre_razon_social TEXT, num_documento TEXT UNIQUE, direccion_fiscal TEXT NULL, telefono TEXT NULL, puntos INTEGER NOT NULL DEFAULT 0, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE catalogos.tipos_documento (id_tipo_documento INTEGER PRIMARY KEY, codigo_sunat TEXT, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE catalogos.tipos_comprobante (id_tipo_comprobante INTEGER PRIMARY KEY, codigo_sunat TEXT, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE catalogos.metodos_pago (id_metodo INTEGER PRIMARY KEY, nombre TEXT, tipo TEXT, requiere_referencia BOOLEAN DEFAULT 0, comision_porcentaje NUMERIC DEFAULT 0, comision_fija NUMERIC DEFAULT 0, estado BOOLEAN DEFAULT 1)');
        DB::statement('CREATE TABLE configuracion.empresa (id_empresa INTEGER PRIMARY KEY, ruc_empresa TEXT NULL, razon_social TEXT NULL, nombre_comercial TEXT NULL, direccion_fiscal TEXT NULL, pie_ticket TEXT NULL, igv_porcentaje NUMERIC, logo_path TEXT NULL, color_primario TEXT NULL, mensaje_whatsapp_comprobante TEXT NULL, mensaje_whatsapp_puntos TEXT NULL)');
        DB::statement('CREATE TABLE configuracion.series_sucursal (id_sucursal INTEGER PRIMARY KEY, serie_boleta TEXT, ult_nro_boleta INTEGER DEFAULT 0, serie_factura TEXT, ult_nro_factura INTEGER DEFAULT 0, serie_guia TEXT NULL, serie_nota_venta TEXT NULL, ult_nro_nota_venta INTEGER DEFAULT 0, created_at DATETIME, updated_at DATETIME)');
        DB::statement('CREATE TABLE operaciones.turnos_caja (id_turno INTEGER PRIMARY KEY, id_usuario INTEGER, id_sucursal INTEGER, id_terminal INTEGER, fecha_apertura DATETIME, fecha_cierre DATETIME, estado TEXT, monto_apertura NUMERIC, monto_cierre_declarado NUMERIC)');
        DB::statement('CREATE TABLE operaciones.movimientos_caja (id_movimiento INTEGER PRIMARY KEY, id_turno INTEGER, id_usuario INTEGER, tipo_movimiento TEXT, monto NUMERIC, motivo TEXT, fecha_movimiento DATETIME)');
        DB::statement("CREATE TABLE operaciones.ventas (id_venta INTEGER PRIMARY KEY, id_sucursal INTEGER, id_cliente INTEGER, id_usuario INTEGER, id_turno INTEGER, id_tipo_comprobante INTEGER, serie TEXT, correlativo INTEGER, fecha_emision DATETIME DEFAULT CURRENT_TIMESTAMP, op_gravadas NUMERIC, op_exoneradas NUMERIC, igv NUMERIC, descuento_global NUMERIC, total_venta NUMERIC, estado_sunat TEXT DEFAULT 'PENDIENTE', id_pedido INTEGER, clave_cobro TEXT, huella_cobro TEXT, mensaje_sunat TEXT NULL, codigo_respuesta_sunat TEXT NULL, intentos_sunat INTEGER DEFAULT 0, ultimo_intento_sunat DATETIME NULL, UNIQUE (id_pedido, clave_cobro))");
        DB::statement('CREATE TABLE operaciones.detalle_ventas (id_detalle INTEGER PRIMARY KEY, id_venta INTEGER, id_precio INTEGER, cantidad NUMERIC, precio_unitario NUMERIC, subtotal NUMERIC, id_detalle_pedido INTEGER)');
        DB::statement('CREATE TABLE operaciones.pagos_ventas (id_pago INTEGER PRIMARY KEY, id_venta INTEGER, id_metodo INTEGER, monto NUMERIC, comision_pasarela NUMERIC DEFAULT 0, nro_referencia TEXT, estado_pago TEXT, monto_recibido NUMERIC, vuelto NUMERIC)');
        DB::statement('CREATE TABLE restaurante.premios (id_premio INTEGER PRIMARY KEY, nombre TEXT, descripcion TEXT NULL, puntos INTEGER, stock INTEGER NULL, estado BOOLEAN DEFAULT 1, orden INTEGER DEFAULT 0, imagen_path TEXT NULL, created_at DATETIME, updated_at DATETIME)');
        DB::statement("CREATE TABLE restaurante.movimientos_puntos (id_movimiento INTEGER PRIMARY KEY, id_cliente INTEGER, tipo TEXT, puntos INTEGER, saldo_resultante INTEGER, id_venta INTEGER NULL, id_premio INTEGER NULL, id_usuario INTEGER NULL, id_sucursal INTEGER NULL, descripcion TEXT, ocurrido_en DATETIME DEFAULT CURRENT_TIMESTAMP)");
        DB::statement("CREATE UNIQUE INDEX restaurante.movimientos_puntos_venta_unique ON movimientos_puntos (id_venta) WHERE tipo = 'ACUMULA'");
        DB::statement('CREATE TABLE restaurante.mermas (id_merma INTEGER PRIMARY KEY, id_sucursal INTEGER, id_usuario INTEGER, id_precio INTEGER, cantidad_base NUMERIC, costo_unitario NUMERIC, clave TEXT, huella TEXT, motivo TEXT, registrada_en DATETIME, UNIQUE (id_sucursal, clave))');

        DB::table('seguridad.roles')->insert([
            ['id_rol' => 1, 'nombre' => 'Administrador General'],
            ['id_rol' => 2, 'nombre' => 'Cajero'],
            ['id_rol' => 5, 'nombre' => 'Mozo'],
        ]);
        DB::table('seguridad.usuarios')->insert([
            ['id_usuario' => 10, 'id_sucursal' => 1, 'id_rol' => 1, 'nombres' => 'Ana'],
            ['id_usuario' => 20, 'id_sucursal' => 1, 'id_rol' => 2, 'nombres' => 'Leo'],
            ['id_usuario' => 30, 'id_sucursal' => 1, 'id_rol' => 5, 'nombres' => 'Luis'],
        ]);
        DB::table('seguridad.permisos')->insert([
            ['id_permiso' => 1, 'codigo' => 'ventas.registrar'], ['id_permiso' => 2, 'codigo' => 'reportes.restaurante'],
        ]);
        DB::table('seguridad.rol_permisos')->insert([['id_rol' => 2, 'id_permiso' => 1], ['id_rol' => 2, 'id_permiso' => 2]]);
        DB::table('catalogos.tipos_documento')->insert([['id_tipo_documento' => 1, 'codigo_sunat' => '0'], ['id_tipo_documento' => 2, 'codigo_sunat' => '6']]);
        DB::table('catalogos.clientes')->insert([
            ['id_cliente' => 1, 'id_tipo_documento' => 1, 'nombre_razon_social' => 'Cliente de prueba', 'num_documento' => '00000000'],
            ['id_cliente' => 2, 'id_tipo_documento' => 2, 'nombre_razon_social' => 'Empresa de prueba', 'num_documento' => '20000000001'],
        ]);
        DB::table('catalogos.tipos_comprobante')->insert([['id_tipo_comprobante' => 1, 'codigo_sunat' => '03'], ['id_tipo_comprobante' => 2, 'codigo_sunat' => '01'], ['id_tipo_comprobante' => 3, 'codigo_sunat' => 'NV']]);
        DB::table('catalogos.metodos_pago')->insert([
            ['id_metodo' => 1, 'nombre' => 'Efectivo', 'tipo' => 'EFECTIVO', 'requiere_referencia' => false],
            ['id_metodo' => 2, 'nombre' => 'Transferencia', 'tipo' => 'TRANSFERENCIA', 'requiere_referencia' => true],
        ]);
        DB::table('configuracion.empresa')->insert(['id_empresa' => 1, 'igv_porcentaje' => 18]);
        DB::table('configuracion.series_sucursal')->insert(['id_sucursal' => 1, 'serie_boleta' => 'B001', 'serie_factura' => 'F001']);
        DB::table('inventario.kardex')->insert([
            ['id_sucursal' => 1, 'id_producto' => 2, 'stock_actual' => 20, 'precio_costo' => 2],
            ['id_sucursal' => 1, 'id_producto' => 3, 'stock_actual' => 10, 'precio_costo' => 4],
        ]);
    }
}
