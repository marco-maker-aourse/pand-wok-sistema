<?php

namespace Tests\Feature;

use App\Http\Controllers\Operaciones\EnviarComprobanteController;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Envío del comprobante por WhatsApp: número del cliente y enlace público firmado. */
class EnviarComprobanteTest extends TestCase
{
    public function test_normaliza_el_celular_guardado_en_la_ficha(): void
    {
        $this->assertSame('987654321', EnviarComprobanteController::celularPeruano('+51 987 654 321'));
        $this->assertSame('987654321', EnviarComprobanteController::celularPeruano('987-654-321'));
        // Un fijo o un número incompleto no se sugiere para WhatsApp.
        $this->assertNull(EnviarComprobanteController::celularPeruano('064 123456'));
        $this->assertNull(EnviarComprobanteController::celularPeruano(null));
    }

    public function test_el_enlace_publico_exige_firma_vigente(): void
    {
        $firmado = URL::temporarySignedRoute('comprobantes.publico', now()->addDays(30), ['venta' => 15]);

        $this->assertStringContainsString('/c/15?expires=', $firmado);
        $this->assertStringContainsString('signature=', $firmado);
        // Cambiar el número de la venta invalida la firma.
        $this->assertFalse(URL::hasValidSignature(request()->create(str_replace('/c/15?', '/c/16?', $firmado))));
        $this->assertTrue(URL::hasValidSignature(request()->create($firmado)));
    }
}
