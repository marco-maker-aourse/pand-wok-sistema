<?php

namespace App\Http\Controllers\Seguridad;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\User;
use App\Services\Seguridad\SesionesActivasService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Auditoría: usuarios conectados ahora y el historial de cambios (quién, qué, cuándo, desde dónde).
 * Un administrador ve todas las sucursales; el resto, solo las sucursales a las que tiene acceso.
 */
class AuditoriaController extends Controller
{
    public function __construct(private readonly SesionesActivasService $sesiones) {}

    public function index(Request $request): Response
    {
        $filtros = $request->validate([
            'usuario' => ['nullable', 'integer'],
            'accion' => ['nullable', Rule::in(Auditoria::ACCIONES)],
            'entidad' => ['nullable', 'string', 'max:60'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $usuario = $request->user();
        $alcance = $this->alcance($usuario);

        $registros = Auditoria::query()
            ->with('sucursal:id_sucursal,nombre')
            ->when($alcance !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereIn('id_sucursal', $alcance)->orWhereNull('id_sucursal')))
            ->when($filtros['usuario'] ?? null, fn (Builder $q, $id) => $q->where('id_usuario', $id))
            ->when($filtros['accion'] ?? null, fn (Builder $q, $accion) => $q->where('accion', $accion))
            ->when($filtros['entidad'] ?? null, fn (Builder $q, $entidad) => $q->where('entidad', $entidad))
            ->when($filtros['desde'] ?? null, fn (Builder $q, $desde) => $q->where('ocurrido_en', '>=', Carbon::parse($desde, 'America/Lima')->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, $hasta) => $q->where('ocurrido_en', '<=', Carbon::parse($hasta, 'America/Lima')->endOfDay()))
            ->when($filtros['buscar'] ?? null, fn (Builder $q, $texto) => $q->whereRaw('LOWER(descripcion) LIKE ?', ['%'.mb_strtolower($texto).'%']))
            ->orderByDesc('ocurrido_en')->orderByDesc('id_auditoria')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Auditoria $a): array => [
                'id' => $a->id_auditoria,
                'ocurrido_en' => $a->ocurrido_en?->toIso8601String(),
                'usuario' => $a->nombre_usuario ?? 'Sistema',
                'id_usuario' => $a->id_usuario,
                'sucursal' => $a->sucursal?->nombre,
                'accion' => $a->accion,
                'entidad' => $a->entidad,
                'id_entidad' => $a->id_entidad,
                'descripcion' => $a->descripcion,
                'cambios' => $a->cambios,
                'ip' => $a->ip,
                'dispositivo' => $a->dispositivo ? SesionesActivasService::dispositivo($a->dispositivo) : null,
            ]);

        return Inertia::render('Seguridad/Auditoria', [
            'registros' => $registros,
            'filtros' => array_merge(['usuario' => null, 'accion' => null, 'entidad' => null, 'desde' => null, 'hasta' => null, 'buscar' => null], $filtros),
            'sesiones' => fn () => $this->sesiones->listar($request->session()->getId(), $alcance),
            'usuarios' => fn () => User::query()->when($alcance !== null, fn (Builder $q) => $q->whereIn('id_sucursal', $alcance))
                ->orderBy('nombres')->get(['id_usuario', 'nombres']),
            'entidades' => fn () => Auditoria::query()->distinct()->orderBy('entidad')->limit(100)->pluck('entidad'),
            'acciones' => Auditoria::ACCIONES,
            'puedeCerrarSesiones' => $usuario->hasPermission('sesiones.cerrar'),
        ]);
    }

    public function cerrarSesion(Request $request, string $clave): RedirectResponse
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $clave), 404);
        try {
            $this->sesiones->cerrar($clave, $request->session()->getId(), $request->user(), $this->alcance($request->user()));
        } catch (DomainException $error) {
            throw ValidationException::withMessages(['sesion' => $error->getMessage()]);
        }

        return back()->with('success', 'Sesión cerrada: esa persona deberá iniciar sesión de nuevo.');
    }

    /** @return array<int>|null null = todas las sucursales */
    private function alcance(User $usuario): ?array
    {
        return $usuario->isAdministrator() ? null : $usuario->sucursalesDisponibles()->pluck('id_sucursal')->map(fn ($id) => (int) $id)->all();
    }
}
