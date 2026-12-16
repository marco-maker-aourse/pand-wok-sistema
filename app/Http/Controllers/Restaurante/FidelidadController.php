<?php

namespace App\Http\Controllers\Restaurante;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Fidelidad\MovimientoPuntos;
use App\Models\Fidelidad\Premio;
use App\Http\Controllers\Operaciones\EnviarComprobanteController;
use App\Services\Configuracion\DatosGeneralesService;
use App\Services\Fidelidad\ImagenPremioService;
use App\Services\Fidelidad\PuntosService;
use App\Services\Mensajes\PlantillaWhatsapp;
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

    public function __construct(private readonly PuntosService $puntos, private readonly ImagenPremioService $imagenes) {}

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
        // DNI, RUC, carné de extranjería o pasaporte.
        $request->merge(['documento' => strtoupper(preg_replace('/[\s.-]/', '', (string) $request->input('documento')))]);
        $documento = $request->validate(
            ['documento' => ['required', 'regex:/^[A-Z0-9]{8,15}$/']],
            ['documento.regex' => 'Escribe un DNI, RUC, carné de extranjería o pasaporte (8 a 15 letras o números).'],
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
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.ImagenPremioService::KB_MAXIMO_SUBIDA, 'dimensions:max_width=6000,max_height=6000'],
            'quitar_imagen' => ['sometimes', 'boolean'],
        ], [
            'nombre.required' => 'Escribe el nombre del premio.',
            'puntos.required' => 'Indica cuántos puntos cuesta.',
            'puntos.min' => 'El premio debe costar al menos 1 punto.',
            'imagen.image' => 'El archivo debe ser una foto.',
            'imagen.mimes' => 'Usa una foto JPG, PNG o WebP.',
            'imagen.max' => 'La foto no puede pesar más de 3 MB.',
            'imagen.dimensions' => 'La foto es demasiado grande (máximo 6000 px por lado).',
        ]);
        $datos['orden'] ??= 0;
        $anterior = $premio?->imagen_path;

        if ($request->hasFile('imagen')) {
            try {
                $datos['imagen_path'] = $this->imagenes->guardar($request->file('imagen'));
            } catch (DomainException $exception) {
                throw \Illuminate\Validation\ValidationException::withMessages(['imagen' => $exception->getMessage()]);
            }
        } elseif ($request->boolean('quitar_imagen')) {
            $datos['imagen_path'] = null;
        }
        unset($datos['imagen'], $datos['quitar_imagen']);

        if ($premio) {
            $premio->update($datos);
        } else {
            Premio::create($datos);
        }
        if (array_key_exists('imagen_path', $datos) && $anterior !== $datos['imagen_path']) {
            $this->imagenes->borrar($anterior);
        }
        Cache::forget(self::CACHE_PUBLICO);

        return back()->with('success', $premio ? 'Premio actualizado.' : 'Premio publicado.');
    }

    /** Mensaje de invitación al club (con el saldo si se eligió un cliente), listo para WhatsApp. */
    public function invitacion(Request $request, DatosGeneralesService $datosGenerales): JsonResponse
    {
        $datos = $request->validate([
            'id_cliente' => ['nullable', 'integer'],
            'celular' => ['nullable', 'regex:/^9\d{8}$/'],
        ], ['celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.']);

        $cliente = isset($datos['id_cliente']) ? Cliente::query()->find($datos['id_cliente']) : null;
        // El celular confirmado al enviar queda como celular del cliente.
        if ($cliente && ($datos['celular'] ?? null) && $datos['celular'] !== EnviarComprobanteController::celularPeruano($cliente->telefono)) {
            Cliente::query()->whereKey($cliente->id_cliente)->update(['telefono' => $datos['celular']]);
        }

        $empresa = $datosGenerales->empresa();
        $enlace = route('puntos.publico');

        return response()->json([
            'enlace' => $enlace,
            'celular_sugerido' => EnviarComprobanteController::celularPeruano($cliente?->telefono),
            'mensaje' => PlantillaWhatsapp::armar(
                PlantillaWhatsapp::plantilla(PlantillaWhatsapp::PUNTOS, $empresa?->mensaje_whatsapp_puntos),
                [
                    'cliente' => PlantillaWhatsapp::nombreCliente($cliente?->nombre_razon_social, $cliente?->num_documento),
                    'empresa' => $empresa?->nombre_comercial ?: ($empresa?->razon_social ?: config('app.name')),
                    'puntos' => number_format((int) ($cliente?->puntos ?? 0)),
                    'enlace' => $enlace,
                ],
            ),
        ]);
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
            'imagen_url' => ImagenPremioService::url($premio->imagen_path),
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
