<?php

namespace Tests\Feature\Restaurante;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Enlace del comprobante enviado por WhatsApp: página con descarga explícita para celulares. */
class ComprobantePublicoTest extends TestCase
{
    use PreparaOperacionRestaurante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararOperacionRestaurante();
    }

    public function test_el_enlace_abre_una_pagina_con_boton_de_descarga(): void
    {
        $id = DB::table('operaciones.ventas')->insertGetId([
            'id_sucursal' => 1, 'id_cliente' => 2, 'id_usuario' => 20, 'id_tipo_comprobante' => 1,
            'serie' => 'B001', 'correlativo' => 123, 'total_venta' => 45.9,
        ]);
        $vence = now()->addDays(30);
        $enlace = URL::temporarySignedRoute('comprobantes.publico', $vence, ['venta' => $id]);

        $pagina = $this->get($enlace)->assertOk()
            ->assertSee('Boleta de venta electrónica')
            ->assertSee('B001-00000123')
            ->assertSee('S/ 45.90')
            ->assertSee('Descargar PDF');

        // Los botones apuntan al PDF firmado, con el mismo vencimiento del enlace recibido.
        preg_match('/href="([^"]+descargar=1[^"]*)"/', $pagina->getContent(), $descarga);
        $this->assertNotEmpty($descarga);
        $url = html_entity_decode($descarga[1]);
        $this->assertStringContainsString("/c/{$id}/pdf?", $url);
        $this->assertStringContainsString('expires='.$vence->getTimestamp(), $url);
        $this->assertTrue(URL::hasValidSignature(request()->create($url)));

        // Sin firma no se entrega el PDF.
        $this->get("/c/{$id}/pdf?descargar=1")->assertForbidden();
    }
}
