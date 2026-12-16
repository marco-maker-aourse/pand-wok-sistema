<?php

namespace Tests\Feature;

use App\Services\Mensajes\PlantillaWhatsapp;
use App\Services\Ventas\GenerarComprobantePdfService;
use PHPUnit\Framework\TestCase;

class PlantillaWhatsappTest extends TestCase
{
    public function test_reemplaza_variables_y_deja_las_desconocidas(): void
    {
        $texto = PlantillaWhatsapp::armar('Hola {cliente}, tu {tipo} {numero} por S/ {total}. {otra}', [
            'cliente' => 'Marco', 'tipo' => 'boleta', 'numero' => 'B001-1', 'total' => '45.90',
        ]);

        $this->assertSame('Hola Marco, tu boleta B001-1 por S/ 45.90. {otra}', $texto);
    }

    public function test_sin_cliente_el_saludo_queda_natural(): void
    {
        $this->assertSame('Hola, gracias.', PlantillaWhatsapp::armar('Hola {cliente}, gracias.', ['cliente' => null]));
    }

    public function test_plantilla_vacia_usa_la_de_por_defecto(): void
    {
        $this->assertSame(PlantillaWhatsapp::POR_DEFECTO['puntos'], PlantillaWhatsapp::plantilla(PlantillaWhatsapp::PUNTOS, '  '));
        $this->assertSame('Mío', PlantillaWhatsapp::plantilla(PlantillaWhatsapp::PUNTOS, 'Mío'));
    }

    public function test_nombre_para_el_saludo(): void
    {
        $this->assertSame('Marco', PlantillaWhatsapp::nombreCliente('MARCO ANTONIO DE LA CRUZ', '71314719'));
        $this->assertSame('Inversiones Pand Wok S.a.c.', PlantillaWhatsapp::nombreCliente('INVERSIONES PAND WOK S.A.C.', '20601234567'));
        $this->assertNull(PlantillaWhatsapp::nombreCliente('CLIENTES VARIOS', '00000000'));
    }

    public function test_acento_del_pdf_solo_acepta_colores_legibles(): void
    {
        $this->assertSame('#b3261e', GenerarComprobantePdfService::acento('#B3261E'));
        $this->assertSame('#1e293b', GenerarComprobantePdfService::acento('#facc15'));
        $this->assertSame('#1e293b', GenerarComprobantePdfService::acento(null));
    }
}
