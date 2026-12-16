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

    private const PESTANAS = ['canje', 'clientes', 'movimientos', 'premios'];

    public function index(Request $request): Response
    {
        $pestana = in_array($request->query('tab'), self::PESTANAS, true) ? $request->query('tab') : 'canje';
        $buscar = trim((string) $request->query('buscar', ''));
        $tipo = in_array($request->query('tipo'), [MovimientoPuntos::ACUMULA, MovimientoPuntos::CANJE, MovimientoPuntos::AJUSTE], true) ? $request->query('tipo') : '';
        $orden = in_array($request->query('orden'), ['puntos', 'nombre', 'reciente'], true) ? $request->query('orden') : 'puntos';
        $inicioMes = now('America/Lima')->startOfMonth()->utc();
        $delMes = MovimientoPuntos::query()->where('ocurrido_en', '>=', $inicioMes);

        return Inertia::render('Fidelidad/Index', [
            'pestana' => $pestana,
            'filtros' => ['buscar' => $buscar, 'tipo' => $tipo, 'orden' => $orden, 'documento' => (string) $request->query('documento', '')],
            'premios' => Premio::query()->orderByDesc('estado')->orderBy('orden')->orderBy('puntos')->get()
                ->map(fn (Premio $premio): array => self::premio($premio)),
            // Solo se consulta el listado de la pestaña abierta.
            'clientes' => $pestana === 'clientes' ? $this->clientesConPuntos($buscar, $orden) : null,
            'movimientos' => $pestana === 'movimientos' ? $this->movimientos($buscar, $tipo) : null,
            'canjes' => $pestana === 'canje' ? $this->ultimosCanjes() : [],
            'resumen' => [
                'clientes_con_puntos' => Cliente::query()->where('puntos', '>', 0)->count(),
                'puntos_vigentes' => (int) Cliente::query()->sum('puntos'),
                'ganados_mes' => (int) (clone $delMes)->where('tipo', MovimientoPuntos::ACUMULA)->sum('puntos'),
                'canjeados_mes' => abs((int) (clone $delMes)->where('tipo', MovimientoPuntos::CANJE)->sum('puntos')),
                'canjes_mes' => (clone $delMes)->where('tipo', MovimientoPuntos::CANJE)->count(),
            ],
            'solesPorPunto' => PuntosService::SOLES_POR_PUNTO,
            'puedeGestionarPremios' => $request->user()->hasPermission('fidelidad.gestionar'),
        ]);
    }

    /** Clientes con saldo, con su total ganado, canjes y último movimiento. */
    private function clientesConPuntos(string $buscar, string $orden)
    {
        $movimientos = fn () => MovimientoPuntos::query()->whereColumn('restaurante.movimientos_puntos.id_cliente', 'catalogos.clientes.id_cliente');
        $consulta = Cliente::query()
            ->where('puntos', '>', 0)
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw('LOWER(nombre_razon_social) LIKE ?', ['%'.mb_strtolower(addcslashes($buscar, '%_\\')).'%'])
                ->orWhere('num_documento', 'LIKE', '%'.strtoupper(addcslashes($buscar, '%_\\')).'%')))
            ->select(['id_cliente', 'nombre_razon_social', 'num_documento', 'telefono', 'puntos'])
            ->selectSub($movimientos()->where('tipo', MovimientoPuntos::ACUMULA)->selectRaw('COALESCE(SUM(puntos), 0)'), 'ganados')
            ->selectSub($movimientos()->where('tipo', MovimientoPuntos::CANJE)->selectRaw('COUNT(*)'), 'canjes')
            ->selectSub($movimientos()->selectRaw('MAX(ocurrido_en)'), 'ultimo_movimiento');

        match ($orden) {
            'nombre' => $consulta->orderBy('nombre_razon_social'),
            'reciente' => $consulta->orderByDesc('ultimo_movimiento'),
            default => $consulta->orderByDesc('puntos')->orderBy('nombre_razon_social'),
        };

        $pagina = $consulta->paginate(20, ['*'], 'pagina')->withQueryString();
        $base = ($pagina->currentPage() - 1) * $pagina->perPage();
        $pagina->through(fn (Cliente $c, int $i): array => [
            'id_cliente' => $c->id_cliente,
            // El puesto solo tiene sentido ordenado por puntos y sin búsqueda.
            'puesto' => $orden === 'puntos' && $buscar === '' ? $base + $i + 1 : null,
            'nombre' => $c->nombre_razon_social,
            'documento' => $c->num_documento,
            'telefono' => $c->telefono,
            'puntos' => (int) $c->puntos,
            'ganados' => (int) $c->ganados,
            'canjes' => (int) $c->canjes,
            'ultimo_movimiento' => $c->ultimo_movimiento ? \Illuminate\Support\Carbon::parse($c->ultimo_movimiento)->toIso8601String() : null,
        ]);

        return $pagina;
    }

    /** Historial completo de puntos, filtrable por tipo y por cliente. */
    private function movimientos(string $buscar, string $tipo)
    {
        return MovimientoPuntos::query()
            ->with(['cliente:id_cliente,nombre_razon_social,num_documento', 'usuario:id_usuario,nombres'])
            ->when($tipo !== '', fn ($q) => $q->where('tipo', $tipo))
            ->when($buscar !== '', fn ($q) => $q->whereHas('cliente', fn ($c) => $c
                ->whereRaw('LOWER(nombre_razon_social) LIKE ?', ['%'.mb_strtolower(addcslashes($buscar, '%_\\')).'%'])
                ->orWhere('num_documento', 'LIKE', '%'.strtoupper(addcslashes($buscar, '%_\\')).'%')))
            ->latest('ocurrido_en')->latest('id_movimiento')
            ->paginate(25, ['*'], 'pagina')->withQueryString()
            ->through(fn (MovimientoPuntos $m): array => [
                'id' => $m->id_movimiento,
                'tipo' => $m->tipo,
                'cliente' => $m->cliente?->nombre_razon_social,
                'documento' => $m->cliente?->num_documento,
                'descripcion' => $m->descripcion,
                'puntos' => (int) $m->puntos,
                'saldo' => (int) $m->saldo_resultante,
                'usuario' => $m->usuario?->nombres,
                'fecha' => $m->ocurrido_en?->toIso8601String(),
            ]);
    }

    private function ultimosCanjes(): array
    {
        return MovimientoPuntos::query()
            ->where('tipo', MovimientoPuntos::CANJE)
            ->with(['cliente:id_cliente,nombre_razon_social,num_documento', 'usuario:id_usuario,nombres'])
            ->latest('ocurrido_en')->limit(8)->get()
            ->map(fn (MovimientoPuntos $m): array => [
                'id' => $m->id_movimiento,
                'cliente' => $m->cliente?->nombre_razon_social,
                'documento' => $m->cliente?->num_documento,
                'descripcion' => $m->descripcion,
                'puntos' => abs($m->puntos),
                'entregado_por' => $m->usuario?->nombres,
                'fecha' => $m->ocurrido_en?->toIso8601String(),
            ])->all();
    }

    /** Ajuste manual de puntos (solo administradores), con motivo obligatorio. */
    public function ajustar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'id_cliente' => ['required', 'integer'],
            'puntos' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'motivo' => ['required', 'string', 'min:5', 'max:150'],
        ], [
            'puntos.not_in' => 'Indica cuántos puntos sumar o restar.',
            'motivo.required' => 'Escribe el motivo del ajuste; queda en el historial.',
            'motivo.min' => 'Describe el motivo con un poco más de detalle.',
        ]);

        try {
            $movimiento = $this->puntos->ajustar((int) $datos['id_cliente'], (int) $datos['puntos'], $datos['motivo'], (int) $request->user()->id_usuario, (int) $request->user()->idSucursalActiva());
        } catch (DomainException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages(['puntos' => $exception->getMessage()]);
        }

        return back()->with('success', "Puntos ajustados. Nuevo saldo: {$movimiento->saldo_resultante}.");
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
