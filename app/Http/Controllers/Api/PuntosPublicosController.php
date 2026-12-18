<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Fidelidad\Premio;
use App\Models\Sucursal;
use App\Services\Configuracion\DatosGeneralesService;
use App\Services\Fidelidad\PuntosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página pública del programa de puntos (sin sesión): premios publicados y
 * consulta de saldo por documento. Solo muestra el saldo y un nombre
 * enmascarado, nunca otros datos del cliente.
 */
class PuntosPublicosController extends Controller
{
    private const SEGUNDOS_CACHE = 60;

    public function pagina(DatosGeneralesService $datos): Response
    {
        $empresa = $datos->empresa();

        return Inertia::render('Publico/Puntos', [
            'premios' => $this->premios(),
            'empresa' => [
                'nombre' => $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: config('app.name')),
                'logo_url' => $datos->logoUrl($empresa?->logo_path),
                // Color de marca de Datos Generales: la página lo usa como color de fachada.
                'color' => $empresa?->color_primario,
            ],
            'locales' => Cache::remember('fidelidad:locales-publicos', self::SEGUNDOS_CACHE, fn (): array => Sucursal::query()
                ->where('estado', true)->orderBy('nombre')
                ->get(['nombre', 'direccion', 'telefono', 'horario_atencion'])
                ->map(fn (Sucursal $local): array => [
                    'nombre' => $local->nombre,
                    'direccion' => $local->direccion,
                    'telefono' => $local->telefono,
                    'horario' => $local->horario_atencion,
                    'mapa' => filled($local->direccion) ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($local->direccion) : null,
                ])->all()),
            'enlace' => route('puntos.publico'),
            'solesPorPunto' => PuntosService::SOLES_POR_PUNTO,
        ]);
    }

    /** Catálogo en JSON, para la web de la carta u otras pantallas públicas. */
    public function premiosJson(): JsonResponse
    {
        return response()->json(['data' => $this->premios()])
            ->header('Cache-Control', 'public, max-age='.self::SEGUNDOS_CACHE);
    }

    public function consultar(Request $request): JsonResponse
    {
        // DNI, RUC, carné de extranjería o pasaporte: letras y números, sin espacios.
        $request->merge(['documento' => strtoupper(preg_replace('/[\s.-]/', '', (string) $request->input('documento')))]);
        $documento = $request->validate(
            ['documento' => ['required', 'regex:/^[A-Z0-9]{8,15}$/']],
            ['documento.required' => 'Escribe tu documento.', 'documento.regex' => 'Escribe tu DNI, RUC, carné de extranjería o pasaporte (8 a 15 letras o números).'],
        )['documento'];

        $cliente = Cliente::query()->where('num_documento', $documento)->where('estado', true)->first(['nombre_razon_social', 'puntos']);

        // Misma respuesta para "no existe" y "sin puntos": no revela quién es cliente.
        return response()->json(['data' => [
            'nombre' => $cliente && $cliente->puntos > 0 ? PuntosService::nombreParcial($cliente->nombre_razon_social, $cliente->num_documento) : null,
            'puntos' => (int) ($cliente->puntos ?? 0),
        ]]);
    }

    private function premios(): array
    {
        return Cache::remember('fidelidad:premios-publicos', self::SEGUNDOS_CACHE, fn (): array => Premio::query()
            ->where('estado', true)
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
            ->orderBy('orden')->orderBy('puntos')
            ->get(['id_premio', 'nombre', 'descripcion', 'puntos', 'stock', 'imagen_path'])
            ->map(fn (Premio $premio): array => [
                'id_premio' => $premio->id_premio,
                'nombre' => $premio->nombre,
                'descripcion' => $premio->descripcion,
                'puntos' => $premio->puntos,
                'imagen_url' => \App\Services\Fidelidad\ImagenPremioService::url($premio->imagen_path),
                // Solo se avisa cuando quedan pocas unidades.
                'ultimas' => $premio->stock !== null && $premio->stock <= 5 ? $premio->stock : null,
            ])->all());
    }
}
