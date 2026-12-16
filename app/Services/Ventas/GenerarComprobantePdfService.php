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
    public const DIRECTORIO = 'sunat/pdf/a4-v2/';

    public function __construct(private readonly PresentarComprobanteService $presentacion) {}

    public function generar(Venta $venta): string
    {
        // El archivo descargable es la representación fiscal final: solo se emite
        // cuando el CDR confirma que el comprobante tiene validez tributaria.
        if ($venta->estado_sunat !== 'ACEPTADO') {
            throw new \DomainException('El PDF oficial estará disponible cuando SUNAT acepte el comprobante.');
        }

        $disk = Storage::disk('local');
        // Los PDF de un diseño anterior se rehacen con el actual (los datos salen de la venta).
        if (filled($venta->enlace_pdf) && str_starts_with($venta->enlace_pdf, self::DIRECTORIO) && $disk->exists($venta->enlace_pdf)) {
            return $venta->enlace_pdf;
        }

        $filename = implode('-', [
            $venta->serie,
            str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT),
        ]).'.pdf';
        $path = self::DIRECTORIO.$filename;

        $comprobante = $this->presentacion->paraVenta($venta);
        $qr = null;
        if (filled($comprobante['qr_fiscal'])) {
            $writer = new Writer(new ImageRenderer(new RendererStyle(160, 4), new SvgImageBackEnd()));
            $qr = 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($comprobante['qr_fiscal']));
        }
        $logo = $this->logo($comprobante['emisor']['logo_path'] ?? null);
        $pdf = Pdf::loadView('pdf.comprobante', compact('comprobante', 'qr', 'logo'))
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            // Solo se incrustan los caracteres usados: el PDF pesa decenas de KB y viaja rápido por WhatsApp.
            ->setOption('isFontSubsettingEnabled', true);

        $disk->put($path, $pdf->output());
        $venta->forceFill(['enlace_pdf' => $path])->save();

        return $path;
    }

    /** Logo de la empresa embebido como data URI: DomPDF no lee archivos remotos. */
    private function logo(?string $ruta): ?string
    {
        if (blank($ruta)) {
            return null;
        }

        $disco = Storage::disk('public');
        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'][$extension] ?? null;
        if ($mime === null || ! $disco->exists($ruta) || $disco->size($ruta) > 2 * 1024 * 1024) {
            return null;
        }

        return "data:{$mime};base64,".base64_encode($disco->get($ruta));
    }
}
