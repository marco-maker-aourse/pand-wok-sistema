<?php

namespace App\Http\Controllers\Restaurante;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Fidelidad\MovimientoPuntos;
use App\Models\Fidelidad\Premio;
use App\Services\Fidelidad\PuntosService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/** Programa de puntos en el sistema: canje en caja por documento y premios publicados. */
class FidelidadController extends Controller
{
    /** Caché del catálogo público (ver PuntosPublicosController). */
    private const CACHE_PUBLICO = 'fidelidad:premios-publicos';

    public function __construct(private readonly PuntosService $puntos) {}

    public function index(Request $request): Response
    {
        $inicioMes = now('America/Lima')->startOfMonth()->utc();

        return Inertia::render('Fidelidad/Index', [
            'premios' => Premio::query()->orderByDesc('estado')->orderBy('orden')->orderBy('puntos')->get()
                ->map(fn (Premio $premio): array => self::premio($premio)),
            'canjes' => MovimientoPuntos::query()
                ->where('tipo', MovimientoPuntos::CANJE)
                ->with(['cliente:id_cliente,nombre_razon_social,num_documento', 'usuario:id_usuario,nombres'])
                ->latest('ocurrido_en')->limit(20)->get()
                ->map(fn (MovimientoPuntos $m): array => [
                    'id' => $m->id_movimiento,
                    'cliente' => $m->cliente?->nombre_razon_social,
                    'documento' => $m->cliente?->num_documento,
                    'descripcion' => $m->descripcion,
                    'puntos' => abs($m->puntos),
                    'entregado_por' => $m->usuario?->nombres,
                    'fecha' => $m->ocurrido_en?->toIso8601String(),
                ]),
            'resumen' => [
                'clientes_con_puntos' => Cliente::query()->where('puntos', '>', 0)->count(),
                'puntos_vigentes' => (int) Cliente::query()->sum('puntos'),
                'canjes_mes' => MovimientoPuntos::query()->where('tipo', MovimientoPuntos::CANJE)->where('ocurrido_en', '>=', $inicioMes)->count(),
            ],
            'solesPorPunto' => PuntosService::SOLES_POR_PUNTO,
            'puedeGestionarPremios' => $request->user()->hasPermission('fidelidad.gestionar'),
        ]);
    }

    /** Busca al cliente por su DNI o RUC para ver su saldo y canjear. */
    public function cliente(Request $request): JsonResponse
    {
        $documento = $request->validate(
            ['documento' => ['required', 'regex:/^(\d{8}|\d{11})$/']],
            ['documento.regex' => 'Escribe un DNI de 8 dígitos o un RUC de 11.'],
        )['documento'];

        $cliente = Cliente::query()->where('num_documento', $documento)->first(['id_cliente', 'nombre_razon_social', 'num_documento', 'puntos']);
        if (! $cliente) {
            return response()->json(['message' => 'Ese documento todavía no tiene compras registradas.'], 404);
        }

        return response()->json(['data' => self::datosCliente($cliente)]);
    }

    public function canjear(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'id_cliente' => ['required', 'integer'],
            'id_premio' => ['required', 'integer'],
        ]);

        try {
            $movimiento = $this->puntos->canjear((int) $datos['id_cliente'], (int) $datos['id_premio'], (int) $request->user()->id_usuario, (int) $request->user()->idSucursalActiva());
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        Cache::forget(self::CACHE_PUBLICO);
        $cliente = Cliente::query()->find($movimiento->id_cliente, ['id_cliente', 'nombre_razon_social', 'num_documento', 'puntos']);

        return response()->json([
            'message' => $movimiento->descripcion,
            'data' => self::datosCliente($cliente),
        ]);
    }

    public function guardarPremio(Request $request, ?Premio $premio = null): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'puntos' => ['required', 'integer', 'min:1', 'max:1000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
            'estado' => ['sometimes', 'boolean'],
        ], [
            'nombre.required' => 'Escribe el nombre del premio.',
            'puntos.required' => 'Indica cuántos puntos cuesta.',
            'puntos.min' => 'El premio debe costar al menos 1 punto.',
        ]);
        $datos['orden'] ??= 0;

        if ($premio) {
            $premio->update($datos);
        } else {
            Premio::create($datos);
        }

        Cache::forget(self::CACHE_PUBLICO);

        return back()->with('success', $premio ? 'Premio actualizado.' : 'Premio publicado.');
    }

    public function retirarPremio(Premio $premio): RedirectResponse
    {
        $premio->update(['estado' => false]);
        Cache::forget(self::CACHE_PUBLICO);

        return back()->with('success', 'El premio ya no se muestra al público.');
    }

    public static function premio(Premio $premio): array
    {
        return [
            'id_premio' => $premio->id_premio,
            'nombre' => $premio->nombre,
            'descripcion' => $premio->descripcion,
            'puntos' => $premio->puntos,
            'stock' => $premio->stock,
            'orden' => $premio->orden,
            'estado' => $premio->estado,
            'disponible' => $premio->disponible(),
        ];
    }

    private static function datosCliente(Cliente $cliente): array
    {
        return [
            'id_cliente' => $cliente->id_cliente,
            'nombre' => $cliente->nombre_razon_social,
            'documento' => $cliente->num_documento,
            'puntos' => (int) $cliente->puntos,
            'movimientos' => MovimientoPuntos::query()->where('id_cliente', $cliente->id_cliente)
                ->latest('ocurrido_en')->limit(8)->get(['id_movimiento', 'tipo', 'puntos', 'descripcion', 'ocurrido_en'])
                ->map(fn (MovimientoPuntos $m): array => [
                    'id' => $m->id_movimiento,
                    'tipo' => $m->tipo,
                    'puntos' => $m->puntos,
                    'descripcion' => $m->descripcion,
                    'fecha' => $m->ocurrido_en?->toIso8601String(),
                ]),
        ];
    }
}
