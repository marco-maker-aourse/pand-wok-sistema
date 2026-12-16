<?php

namespace Tests\Feature;

use App\Services\Ventas\GenerarComprobantePdfService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LogoComprobanteTest extends TestCase
{
    private function imagen(callable $guardar): string
    {
        $lienzo = imagecreatetruecolor(20, 20);
        ob_start();
        $guardar($lienzo);

        return (string) ob_get_clean();
    }

    public function test_embebe_el_logo_png_de_datos_generales(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('logos/empresa.png', $this->imagen(fn ($i) => imagepng($i)));

        $logo = app(GenerarComprobantePdfService::class)->logo('logos/empresa.png');

        $this->assertStringStartsWith('data:image/png;base64,', $logo);
    }

    public function test_convierte_el_logo_webp_a_png(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD sin WebP.');
        }
        Storage::fake('public');
        Storage::disk('public')->put('logos/empresa.webp', $this->imagen(fn ($i) => imagewebp($i)));

        $logo = app(GenerarComprobantePdfService::class)->logo('logos/empresa.webp');

        $this->assertStringStartsWith('data:image/png;base64,', $logo);
    }

    public function test_sin_logo_o_archivo_inexistente_no_falla(): void
    {
        Storage::fake('public');
        $servicio = app(GenerarComprobantePdfService::class);

        $this->assertNull($servicio->logo(null));
        $this->assertNull($servicio->logo('logos/no-existe.png'));
    }
}
