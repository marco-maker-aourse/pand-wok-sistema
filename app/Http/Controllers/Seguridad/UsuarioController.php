<?php

namespace App\Http\Controllers\Seguridad;

use App\Http\Controllers\Controller;

use App\Exceptions\DocumentLookupException;
use App\Http\Requests\Seguridad\StoreUsuarioRequest;
use App\Services\External\DocumentLookupService;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UsuarioController extends Controller
{
    /**
     * Punto de partida del alta: con el DNI se sabe si la persona ya tiene
     * cuenta (para editarla en vez de duplicarla) y, si no, se traen sus
     * nombres desde RENIEC. Si la consulta externa falla, el alta sigue a mano.
     */
    public function consultarDocumento(Request $request, DocumentLookupService $lookup): JsonResponse
    {
        $documento = $request->validate(
            ['documento' => ['required', 'digits:8']],
            ['documento.required' => 'Escribe el DNI.', 'documento.digits' => 'El DNI debe tener 8 dígitos.'],
        )['documento'];

        $existente = User::query()
            ->with(['rol:id_rol,nombre', 'sucursal:id_sucursal,nombre', 'sucursales:id_sucursal,nombre'])
            ->where('num_documento', $documento)
            ->first();

        if ($existente) {
            $actor = $request->user();
            $editable = $actor->isAdministrator() || (int) $actor->idSucursalActiva() === (int) $existente->id_sucursal;

            return response()->json([
                'registrado' => true,
                'editable' => $editable,
                // Fuera de su sede, el gestor solo sabe que el DNI ya está en uso y dónde.
                'usuario' => $editable
                    ? UsuarioPageController::fila($existente)
                    : ['nombres' => $existente->nombres, 'sucursal' => $existente->sucursal?->nombre],
            ]);
        }

        if (! $lookup->isConfigured('dni')) {
            return response()->json([
                'registrado' => false,
                'persona' => null,
                'aviso' => 'La consulta a RENIEC no está configurada. Escribe los nombres a mano.',
            ]);
        }

        try {
            $persona = $lookup->lookup('dni', $documento);
        } catch (DocumentLookupException $exception) {
            return response()->json([
                'registrado' => false,
                'persona' => null,
                'aviso' => $exception->status === 404
                    ? 'RENIEC no tiene datos para este DNI. Verifica el número o escribe los nombres a mano.'
                    : $exception->getMessage().' Puedes escribir los nombres a mano.',
            ]);
        }

        return response()->json([
            'registrado' => false,
            'persona' => ['nombres' => mb_strtoupper($persona['nombre'])],
        ]);
    }

    public function store(StoreUsuarioRequest $request): RedirectResponse|JsonResponse
    {
        $data = collect($request->validated())->except('sucursales_adicionales')->all();
        $this->verificarSucursalAdministrable($request, (int) $data['id_sucursal']);

        $usuario = DB::transaction(function () use ($data, $request) {
            // El casting 'hashed' en User.php encripta la contraseña automáticamente
            $usuario = User::create($data);
            // La sede y las sucursales de acceso nacen sincronizadas.
            $this->sincronizarSucursales($usuario, $request->sucursalesAdicionales() ?? []);

            return $usuario;
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario creado correctamente.',
                'data' => $usuario,
            ], 201);
        }

        return to_route('usuarios.index')->with('success', 'Usuario creado correctamente.');
    }

    public function update(StoreUsuarioRequest $request, User $usuario): RedirectResponse|JsonResponse
    {
        $data = collect($request->validated())->except('sucursales_adicionales')->all();
        $this->verificarSucursalAdministrable($request, (int) $usuario->id_sucursal);
        $this->verificarSucursalAdministrable($request, (int) $data['id_sucursal']);

        DB::transaction(function () use ($data, $usuario, $request) {
            // Si la contraseña no se modifica en el formulario, se remueve del array
            if (blank($data['password'] ?? null)) {
                unset($data['password']);
            }
            if (blank($data['pin_cajero'] ?? null)) {
                unset($data['pin_cajero']);
            }

            $sedeAnterior = (int) $usuario->id_sucursal;
            $usuario->update($data);

            // Si quien edita no gestiona sucursales (no es administrador), se
            // conservan las asignaciones existentes; solo se actualiza la sede.
            $adicionales = $request->sucursalesAdicionales()
                ?? $usuario->sucursales()->pluck('configuracion.sucursales.id_sucursal')
                    ->map(fn ($id): int => (int) $id)
                    ->reject(fn (int $id): bool => $id === $sedeAnterior)
                    ->all();
            $this->sincronizarSucursales($usuario, $adicionales);
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario actualizado correctamente.',
                'data' => $usuario->fresh(),
            ]);
        }

        return to_route('usuarios.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function destroy(Request $request, User $usuario): RedirectResponse|JsonResponse
    {
        // Impide que un usuario se desactive a sí mismo
        abort_if($request->user()->is($usuario), 422, 'No puedes desactivar tu propia sesión.');
        $this->verificarSucursalAdministrable($request, (int) $usuario->id_sucursal);

        $usuario->update(['estado' => false]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Usuario desactivado correctamente.',
            ]);
        }

        return to_route('usuarios.index')->with('success', 'Usuario desactivado; su historial se conserva.');
    }

    public function updatePermissions(Request $request, Rol $rol): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'permisos' => ['present', 'array'],
            'permisos.*' => ['integer', 'exists:seguridad.permisos,id_permiso'],
        ]);

        DB::transaction(function () use ($rol, $data) {
            RolController::sincronizarPermisos($rol, $data['permisos']);
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Permisos del rol actualizados correctamente.',
            ]);
        }

        return back()->with('success', 'Permisos del rol actualizados correctamente.');
    }

    /** Un administrador de sede no puede gestionar cuentas ajenas a su sucursal. */
    private function verificarSucursalAdministrable(Request $request, int $idSucursal): void
    {
        $actor = $request->user();
        abort_unless($actor->isAdministrator() || (int) $actor->idSucursalActiva() === $idSucursal, 403, 'No puedes administrar usuarios de otra sucursal.');
    }

    /** La sede siempre figura entre las sucursales de acceso, junto con las adicionales. */
    private function sincronizarSucursales(User $usuario, array $adicionales): void
    {
        $antes = $usuario->sucursales()->pluck('nombre', 'configuracion.sucursales.id_sucursal')->all();
        $usuario->sucursales()->sync(
            collect([(int) $usuario->id_sucursal, ...$adicionales])->unique()->values()->all()
        );
        $despues = $usuario->sucursales()->pluck('nombre', 'configuracion.sucursales.id_sucursal')->all();
        app(\App\Services\Seguridad\RegistrarAuditoria::class)->registrarLista(
            \App\Models\Auditoria::ACTUALIZAR, 'Usuario', $usuario->id_usuario, "el usuario «{$usuario->nombres}»", 'sucursales', $antes, $despues);
    }
}
