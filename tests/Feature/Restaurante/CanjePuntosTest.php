<?php

namespace Tests\Feature\Restaurante;

use App\Models\Fidelidad\MovimientoPuntos;
use App\Models\Fidelidad\Premio;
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
