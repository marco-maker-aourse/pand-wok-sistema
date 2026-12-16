<?php

namespace App\Http\Controllers\Operaciones;

use App\Http\Controllers\Controller;
use App\Models\Venta;
use App\Services\Configuracion\DatosGeneralesService;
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

        $venta->loadMissing(['cliente:id_cliente,nombre_razon_social,num_documento,telefono', 'comprobante:id_tipo_comprobante,codigo_sunat']);
        $numero = $venta->serie.'-'.str_pad((string) $venta->correlativo, 8, '0', STR_PAD_LEFT);
        $enlace = URL::temporarySignedRoute('comprobantes.publico', now()->addDays(self::DIAS_VIGENCIA), ['venta' => $venta->id_venta]);
        $mensaje = $this->mensaje($venta, $numero, $enlace);
        $celular = $datos['celular'] ?? null;

        // El primer celular usado queda en la ficha del cliente para sugerirlo la próxima vez.
        if ($celular && $venta->cliente && blank($venta->cliente->telefono) && ! preg_match('/^0+$/', (string) $venta->cliente->num_documento)) {
            $venta->cliente->forceFill(['telefono' => $celular])->save();
        }

        return response()->json([
            'numero' => $numero,
            'archivo' => "{$numero}.pdf",
            'enlace' => $enlace,
            'vence_en_dias' => self::DIAS_VIGENCIA,
            'mensaje' => $mensaje,
            'celular_sugerido' => self::celularPeruano($venta->cliente?->telefono),
            'whatsapp' => $celular ? 'https://wa.me/51'.$celular.'?text='.rawurlencode($mensaje) : null,
        ]);
    }

    /** Ruta pública: solo responde con una firma válida y vigente para esta venta. */
    public function publico(Venta $venta, GenerarComprobantePdfService $pdf): Response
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
        ], 'inline');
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
        $tipo = $venta->comprobante?->codigo_sunat === '01' ? 'factura electrónica' : 'boleta de venta electrónica';
        $nombre = $venta->cliente && ! preg_match('/^0+$/', (string) $venta->cliente->num_documento)
            ? ' '.mb_convert_case(mb_strtolower((string) $venta->cliente->nombre_razon_social), MB_CASE_TITLE)
            : '';
        $emisor = app(DatosGeneralesService::class)->emisor((int) $venta->id_sucursal);
        $empresa = $emisor?->nombre_comercial ?: ($emisor?->razon_social ?: config('app.name'));

        return "Hola{$nombre}, gracias por su compra en {$empresa}.\n"
            ."Su {$tipo} {$numero} por S/ ".number_format((float) $venta->total_venta, 2).":\n"
            ."{$enlace}\n"
            .'(El enlace vence en '.self::DIAS_VIGENCIA.' días.)';
    }
}
