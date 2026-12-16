<?php

namespace Tests\Feature\Restaurante;

use App\Models\Fidelidad\MovimientoPuntos;
use App\Models\Fidelidad\Premio;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use App\Models\Venta;
use App\Services\Fidelidad\PuntosService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Acumulación y canje de puntos sobre la base de prueba del restaurante. */
class CanjePuntosTest extends TestCase
{
    use PreparaOperacionRestaurante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararOperacionRestaurante();
    }

    public function test_la_pagina_publica_consulta_por_carne_de_extranjeria(): void
    {
        DB::table('catalogos.clientes')->insert(['id_cliente' => 90, 'id_tipo_documento' => 1, 'nombre_razon_social' => 'GARCIA PEREZ JOSE LUIS', 'num_documento' => '001234567', 'puntos' => 80, 'estado' => true]);

        $this->postJson('/puntos/consulta', ['documento' => '001234567'])
            ->assertOk()
            ->assertJsonPath('data.puntos', 80)
            ->assertJsonPath('data.nombre', 'Garcia P* J*');

        // Pasaporte con letras, escrito en minúsculas y con espacios.
        DB::table('catalogos.clientes')->insert(['id_cliente' => 91, 'id_tipo_documento' => 1, 'nombre_razon_social' => 'SMITH JOHN', 'num_documento' => 'AB1234567', 'puntos' => 12, 'estado' => true]);
        $this->postJson('/puntos/consulta', ['documento' => 'ab 123 4567'])->assertOk()->assertJsonPath('data.puntos', 12);

        $this->postJson('/puntos/consulta', ['documento' => '123'])->assertStatus(422);
    }

    public function test_lista_quienes_tienen_puntos_con_puesto_e_historial(): void
    {
        $puntos = app(PuntosService::class);
        DB::table('catalogos.clientes')->insert(['id_cliente' => 90, 'id_tipo_documento' => 1, 'nombre_razon_social' => 'ZEGARRA LUZ', 'num_documento' => '41234567', 'puntos' => 0, 'estado' => true]);
        $puntos->acumularPorVenta($this->venta(2, 45.90));
        $puntos->ajustar(90, 120, 'Cortesía por reclamo', 10, 1);
        $cajero = User::query()->findOrFail(20);

        $this->actingAs($cajero)->get('/fidelidad?tab=clientes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('pestana', 'clientes')
            ->where('clientes.total', 2)
            ->where('clientes.data.0.nombre', 'ZEGARRA LUZ')
            ->where('clientes.data.0.puesto', 1)
            ->where('clientes.data.1.puntos', 45)
            ->where('clientes.data.1.ganados', 45)
            ->where('resumen.ganados_mes', 45)
            ->where('movimientos', null));

        $this->actingAs($cajero)->get('/fidelidad?tab=movimientos&tipo=AJUSTE')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('movimientos.total', 1)
            ->where('movimientos.data.0.puntos', 120)
            ->where('movimientos.data.0.descripcion', 'Ajuste: Cortesía por reclamo'));
    }

    public function test_solo_el_administrador_ajusta_y_el_saldo_no_queda_negativo(): void
    {
        DB::table('catalogos.clientes')->where('id_cliente', 2)->update(['puntos' => 30]);

        // El cajero no tiene fidelidad.gestionar.
        $this->actingAs(User::query()->findOrFail(20))->post('/fidelidad/ajustes', ['id_cliente' => 2, 'puntos' => 10, 'motivo' => 'Prueba de cajero'])->assertForbidden();

        $admin = User::query()->findOrFail(10);
        $this->actingAs($admin)->post('/fidelidad/ajustes', ['id_cliente' => 2, 'puntos' => -50, 'motivo' => 'Corrección de venta'])->assertSessionHasErrors('puntos');
        $this->actingAs($admin)->post('/fidelidad/ajustes', ['id_cliente' => 2, 'puntos' => -20, 'motivo' => 'x'])->assertSessionHasErrors('motivo');
        $this->actingAs($admin)->post('/fidelidad/ajustes', ['id_cliente' => 2, 'puntos' => -20, 'motivo' => 'Corrección de venta'])->assertSessionHasNoErrors();

        $this->assertSame(10, (int) DB::table('catalogos.clientes')->where('id_cliente', 2)->value('puntos'));
        $this->assertDatabaseHas('restaurante.movimientos_puntos', ['id_cliente' => 2, 'tipo' => 'AJUSTE', 'puntos' => -20, 'saldo_resultante' => 10, 'id_usuario' => 10]);
    }

    public function test_clientes_varios_no_acumula_puntos(): void
    {
        $venta = $this->venta(1, 85.50);

        $this->assertSame(0, app(PuntosService::class)->acumularPorVenta($venta));
        $this->assertSame(0, (int) DB::table('catalogos.clientes')->where('id_cliente', 1)->value('puntos'));
        $this->assertDatabaseCount('restaurante.movimientos_puntos', 0);
    }

    public function test_la_misma_venta_no_suma_dos_veces(): void
    {
        $venta = $this->venta(2, 45.90);
        $puntos = app(PuntosService::class);

        $this->assertSame(45, $puntos->acumularPorVenta($venta));
        $this->assertSame(0, $puntos->acumularPorVenta($venta));
        $this->assertSame(45, (int) DB::table('catalogos.clientes')->where('id_cliente', 2)->value('puntos'));
    }

    public function test_el_canje_descuenta_puntos_y_stock(): void
    {
        DB::table('catalogos.clientes')->where('id_cliente', 2)->update(['puntos' => 120]);
        $premio = Premio::create(['nombre' => 'Gaseosa personal', 'puntos' => 50, 'stock' => 1, 'estado' => true, 'orden' => 0]);

        $movimiento = app(PuntosService::class)->canjear(2, $premio->id_premio, 20, 1);

        $this->assertSame(MovimientoPuntos::CANJE, $movimiento->tipo);
        $this->assertSame(-50, $movimiento->puntos);
        $this->assertSame(70, (int) DB::table('catalogos.clientes')->where('id_cliente', 2)->value('puntos'));
        $this->assertSame(0, $premio->fresh()->stock);

        // Sin stock ya no se puede volver a canjear.
        $this->expectException(DomainException::class);
        app(PuntosService::class)->canjear(2, $premio->id_premio, 20, 1);
    }

    public function test_no_canjea_sin_puntos_suficientes(): void
    {
        DB::table('catalogos.clientes')->where('id_cliente', 2)->update(['puntos' => 30]);
        $premio = Premio::create(['nombre' => 'Chaufa personal', 'puntos' => 150, 'estado' => true, 'orden' => 0]);

        try {
            app(PuntosService::class)->canjear(2, $premio->id_premio, 20, 1);
            $this->fail('Debió rechazar el canje.');
        } catch (DomainException $exception) {
            $this->assertSame('Le faltan 120 puntos para este premio.', $exception->getMessage());
        }
        $this->assertSame(30, (int) DB::table('catalogos.clientes')->where('id_cliente', 2)->value('puntos'));
        $this->assertDatabaseCount('restaurante.movimientos_puntos', 0);
    }

    private function venta(int $cliente, float $total): Venta
    {
        $id = DB::table('operaciones.ventas')->insertGetId([
            'id_sucursal' => 1, 'id_cliente' => $cliente, 'id_usuario' => 20, 'id_tipo_comprobante' => 1,
            'serie' => 'B001', 'correlativo' => 1, 'total_venta' => $total,
        ]);

        return Venta::withoutGlobalScopes()->findOrFail($id);
    }
}
