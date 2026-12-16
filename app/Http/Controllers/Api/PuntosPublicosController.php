<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Fidelidad\Premio;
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
            ],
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
        $documento = $request->validate(
            ['documento' => ['required', 'regex:/^(\d{8}|\d{11})$/']],
            ['documento.required' => 'Escribe tu DNI.', 'documento.regex' => 'Escribe tu DNI (8 dígitos) o RUC (11 dígitos).'],
        )['documento'];

        $cliente = Cliente::query()->where('num_documento', $documento)->where('estado', true)->first(['nombre_razon_social', 'puntos']);

        // Misma respuesta para "no existe" y "sin puntos": no revela quién es cliente.
        return response()->json(['data' => [
            'nombre' => $cliente && $cliente->puntos > 0 ? PuntosService::nombreParcial($cliente->nombre_razon_social) : null,
            'puntos' => (int) ($cliente->puntos ?? 0),
        ]]);
    }

    private function premios(): array
    {
        return Cache::remember('fidelidad:premios-publicos', self::SEGUNDOS_CACHE, fn (): array => Premio::query()
            ->where('estado', true)
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
            ->orderBy('orden')->orderBy('puntos')
            ->get(['id_premio', 'nombre', 'descripcion', 'puntos', 'stock'])
            ->map(fn (Premio $premio): array => [
                'id_premio' => $premio->id_premio,
                'nombre' => $premio->nombre,
                'descripcion' => $premio->descripcion,
                'puntos' => $premio->puntos,
                // Solo se avisa cuando quedan pocas unidades.
                'ultimas' => $premio->stock !== null && $premio->stock <= 5 ? $premio->stock : null,
            ])->all());
    }
}
