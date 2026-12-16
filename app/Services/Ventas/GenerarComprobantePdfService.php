<?php

namespace App\Services\Ventas;

use App\Models\Venta;
use App\Services\Comprobantes\PresentarComprobanteService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Genera la representación impresa desde la venta persistida, nunca desde el navegador. */
class GenerarComprobantePdfService
{
    /** Cambiar el sufijo al rediseñar la plantilla hace que los PDF existentes se regeneren. */
    public const DIRECTORIO = 'sunat/pdf/a4-v4/';

    public function __construct(private readonly PresentarComprobanteService $presentacion) {}

    public function generar(Venta $venta): string
    {
        // El archivo descargable es la representación fiscal final: solo se emite
        // cuando el CDR confirma que el comprobante tiene validez tributaria.
        if ($venta->estado_sunat !== 'ACEPTADO') {
            throw new \DomainException('El PDF oficial estará disponible cuando SUNAT acepte el comprobante.');
        }

        $disk = Storage::disk('local');
        $comprobante = $this->presentacion->paraVenta($venta);
        $colorMarca = app(\App\Services\Configuracion\DatosGeneralesService::class)->empresa()?->color_primario;

        // El nombre lleva una huella de los datos del emisor (logo, teléfono, dirección,
        // color): si se cambian en Datos generales o Sucursales, el PDF se rehace solo.
        $huella = substr(sha1(json_encode([$comprobante['emisor'], $colorMarca])), 0, 8);
        $filename = implode('-', [
            $venta->serie,
            str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT),
            $huella,
        ]).'.pdf';
        $path = self::DIRECTORIO.$filename;

        if ($venta->enlace_pdf === $path && $disk->exists($path)) {
            return $path;
        }
        // El PDF anterior de esta venta ya no sirve.
        if (filled($venta->enlace_pdf) && str_starts_with($venta->enlace_pdf, 'sunat/pdf/') && $venta->enlace_pdf !== $path) {
            $disk->delete($venta->enlace_pdf);
        }
        $qr = null;
        if (filled($comprobante['qr_fiscal'])) {
            $writer = new Writer(new ImageRenderer(new RendererStyle(160, 4), new SvgImageBackEnd()));
            $qr = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($comprobante['qr_fiscal']));
        }
        $logo = $this->logo($comprobante['emisor']['logo_path'] ?? null);
        $acento = self::acento($colorMarca);
        $pdf = Pdf::loadView('pdf.comprobante', compact('comprobante', 'qr', 'logo', 'acento'))
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            // Solo se incrustan los caracteres usados: el PDF pesa decenas de KB y viaja rápido por WhatsApp.
            ->setOption('isFontSubsettingEnabled', true);

        $disk->put($path, $pdf->output());
        $venta->forceFill(['enlace_pdf' => $path])->save();

        return $path;
    }

    /** Logo de la empresa embebido como data URI: DomPDF no lee archivos remotos. */
    /**
     * Color de acento del PDF: el de la marca si es lo bastante oscuro para leerse
     * sobre blanco (contraste ≥ 4.5:1); si no, gris pizarra.
     */
    public static function acento(?string $hex): string
    {
        if (! preg_match('/^#?([0-9a-f]{6})$/i', trim((string) $hex), $m)) {
            return '#1e293b';
        }
        $canal = function (int $valor): float {
            $c = $valor / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = array_map(fn ($i) => $canal(hexdec(substr($m[1], $i, 2))), [0, 2, 4]);
        $luminancia = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        return 1.05 / ($luminancia + 0.05) >= 4.5 ? '#'.strtolower($m[1]) : '#1e293b';
    }

    /** Logo de Datos generales embebido en el PDF (PNG, JPG, GIF o WebP convertido a PNG). */
    public function logo(?string $ruta): ?string
    {
        if (blank($ruta)) {
            return null;
        }

        $disco = Storage::disk('public');
        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'][$extension] ?? null;
        if ($mime === null || ! $disco->exists($ruta) || $disco->size($ruta) > 2 * 1024 * 1024) {
            return null;
        }
        $bytes = $disco->get($ruta);

        // DomPDF no siempre lee WebP: se convierte a PNG conservando la transparencia.
        if ($mime === 'image/webp') {
            $imagen = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
            if ($imagen === false) {
                return null;
            }
            imagesavealpha($imagen, true);
            ob_start();
            imagepng($imagen);
            $bytes = (string) ob_get_clean();
            imagedestroy($imagen);
            $mime = 'image/png';
        }

        return "data:{$mime};base64,".base64_encode($bytes);
    }
}
