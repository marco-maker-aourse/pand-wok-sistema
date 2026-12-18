<?php

namespace App\Http\Controllers\Operaciones;

use App\Http\Controllers\Controller;
use App\Models\Venta;
use App\Services\Configuracion\DatosGeneralesService;
use App\Services\Mensajes\PlantillaWhatsapp;
use App\Services\Ventas\GenerarComprobantePdfService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Envío del comprobante al cliente por WhatsApp sin API de pago: el sistema
 * genera el PDF y un enlace firmado que vence; el cajero lo manda desde
 * WhatsApp al número que indique el cliente.
 */
class EnviarComprobanteController extends Controller
{
    /** Días que el cliente puede abrir el enlace antes de que caduque. */
    public const DIAS_VIGENCIA = 30;

    public function preparar(Request $request, Venta $venta, GenerarComprobantePdfService $pdf): JsonResponse
    {
        abort_unless((int) $venta->id_sucursal === (int) $request->user()->idSucursalActiva(), 404);

        $datos = $request->validate([
            'celular' => ['nullable', 'regex:/^9\d{8}$/'],
        ], [
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
        ]);

        try {
            $pdf->generar($venta);
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $venta->loadMissing(['cliente:id_cliente,nombre_razon_social,num_documento,telefono,puntos', 'comprobante:id_tipo_comprobante,codigo_sunat']);
        $numero = $venta->serie.'-'.str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT);
        $enlace = URL::temporarySignedRoute('comprobantes.publico', now()->addDays(self::DIAS_VIGENCIA), ['venta' => $venta->id_venta]);
        $mensaje = $this->mensaje($venta, $numero, $enlace);
        $celular = $datos['celular'] ?? null;

        // El primer celular usado queda en la ficha del cliente para sugerirlo la próxima vez.
        if ($celular && $venta->cliente && $celular !== self::celularPeruano($venta->cliente->telefono) && ! preg_match('/^0+$/', (string) $venta->cliente->num_documento)) {
            $venta->cliente->forceFill(['telefono' => $celular])->save();
        }

        return response()->json([
            'numero' => $numero,
            'archivo' => "{$numero}.pdf",
            'enlace' => $enlace,
            'vence_en_dias' => self::DIAS_VIGENCIA,
            'mensaje' => $mensaje,
            'celular_sugerido' => self::celularPeruano($venta->cliente?->telefono),
            'whatsapp' => $celular ? 'https://api.whatsapp.com/send?phone=51'.$celular.'&text='.rawurlencode($mensaje) : null,
        ]);
    }

    /** Ruta pública: solo responde con una firma válida y vigente para esta venta. */
    /**
     * Página del enlace enviado por WhatsApp: muestra el comprobante y ofrece
     * descargarlo. En celulares el navegador de WhatsApp no siempre abre ni guarda
     * un PDF directo, así que la descarga va en un botón explícito.
     */
    public function publico(Request $request, Venta $venta): \Illuminate\Contracts\View\View
    {
        $venta->loadMissing(['comprobante:id_tipo_comprobante,codigo_sunat']);
        $empresa = app(DatosGeneralesService::class)->empresa();
        // Los enlaces internos vencen igual que el enlace recibido.
        $vence = now()->setTimestamp((int) $request->query('expires', now()->addDay()->getTimestamp()));
        $firmar = fn (bool $descargar): string => URL::temporarySignedRoute('comprobantes.pdf', $vence, ['venta' => $venta->id_venta] + ($descargar ? ['descargar' => 1] : []));

        return view('comprobante-publico', [
            'empresa' => $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: config('app.name')),
            'logo' => app(DatosGeneralesService::class)->logoUrl($empresa?->logo_path),
            'color' => GenerarComprobantePdfService::acento($empresa?->color_primario),
            'tipo' => match ($venta->comprobante?->codigo_sunat) {
                '01' => 'Factura electrónica',
                '03' => 'Boleta de venta electrónica',
                default => 'Nota de venta',
            },
            'numero' => $venta->serie.'-'.str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT),
            'fecha' => $venta->fecha_emision?->timezone('America/Lima')->format('d/m/Y H:i'),
            'total' => number_format((float) $venta->total_venta, 2),
            'descargar' => $firmar(true),
            'ver' => $firmar(false),
            'vence' => $vence->timezone('America/Lima')->format('d/m/Y'),
        ]);
    }

    /** El PDF en sí: para ver en el navegador o, con ?descargar=1, como archivo. */
    public function pdf(Request $request, Venta $venta, GenerarComprobantePdfService $pdf): Response
    {
        try {
            $ruta = $pdf->generar($venta);
        } catch (DomainException) {
            abort(404);
        }

        $numero = $venta->serie.'-'.str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT);

        return Storage::disk('local')->response($ruta, "{$numero}.pdf", [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ], $request->boolean('descargar') ? 'attachment' : 'inline');
    }

    /** Normaliza un teléfono guardado (con +51, espacios o guiones) a 9 dígitos de celular. */
    public static function celularPeruano(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefono);
        if (strlen($digitos) === 11 && str_starts_with($digitos, '51')) {
            $digitos = substr($digitos, 2);
        }

        return preg_match('/^9\d{8}$/', $digitos) ? $digitos : null;
    }

    private function mensaje(Venta $venta, string $numero, string $enlace): string
    {
        $empresa = app(DatosGeneralesService::class)->empresa();
        $cliente = $venta->cliente;

        return PlantillaWhatsapp::armar(
            PlantillaWhatsapp::plantilla(PlantillaWhatsapp::COMPROBANTE, $empresa?->mensaje_whatsapp_comprobante),
            [
                'cliente' => PlantillaWhatsapp::nombreCliente($cliente?->nombre_razon_social, $cliente?->num_documento),
                'empresa' => $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: config('app.name')),
                'tipo' => $venta->comprobante?->codigo_sunat === '01' ? 'factura electrónica' : 'boleta electrónica',
                'numero' => $numero,
                'total' => number_format((float) $venta->total_venta, 2),
                'enlace' => $enlace,
                'dias' => self::DIAS_VIGENCIA,
                'puntos' => (int) ($cliente?->puntos ?? 0),
            ],
        );
    }
}
