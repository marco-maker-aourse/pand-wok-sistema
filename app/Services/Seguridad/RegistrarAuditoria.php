<?php

namespace App\Services\Seguridad;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Escribe en seguridad.auditoria quién hizo qué, cuándo y desde dónde.
 *
 * - Nunca guarda secretos: contraseñas, PIN, tokens y claves se registran como "[oculto]".
 * - Toma usuario, sucursal activa, IP, dispositivo y ruta de la petición en curso; desde la
 *   consola o una cola queda como "Sistema".
 * - Un fallo al auditar se registra en el log pero no detiene la operación del restaurante
 *   (cobrar o enviar a cocina es más urgente que el historial).
 */
class RegistrarAuditoria
{
    /** Campos cuyo valor nunca se guarda. */
    private const SENSIBLES = '/(password|contrasena|clave|pin|token|secret|hash|remember|certificado)/i';

    /** Campos técnicos que no aportan al historial. */
    private const IGNORADOS = ['created_at', 'updated_at', 'remember_token', 'ultimo_contacto_en', 'ultima_verificacion', 'ultima_impresion',
        'ultimo_resultado_impresion', 'ultimo_error_impresion', 'estado_conexion', 'ultimo_error_conexion', 'version_agente'];

    /**
     * @param  array<string, array{antes: mixed, despues: mixed}>|null  $cambios
     */
    public function registrar(string $accion, string $entidad, int|string|null $idEntidad, string $descripcion, ?array $cambios = null, ?User $usuario = null): void
    {
        try {
            $usuario ??= Auth::user();
            $peticion = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            DB::table('seguridad.auditoria')->insert([
                'ocurrido_en' => now(),
                'id_usuario' => $usuario?->id_usuario,
                'nombre_usuario' => $usuario ? mb_substr((string) $usuario->nombres, 0, 150) : 'Sistema',
                'id_sucursal' => $usuario && method_exists($usuario, 'idSucursalActiva') ? $this->sucursal($usuario) : null,
                'accion' => $accion,
                'entidad' => mb_substr($entidad, 0, 60),
                'id_entidad' => $idEntidad !== null ? mb_substr((string) $idEntidad, 0, 64) : null,
                'descripcion' => mb_substr($descripcion, 0, 255),
                'cambios' => $cambios ? json_encode($cambios, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                'ip' => $peticion?->ip(),
                'dispositivo' => $peticion ? mb_substr((string) $peticion->userAgent(), 0, 160) : null,
                'ruta' => $peticion ? mb_substr($peticion->method().' '.$peticion->path(), 0, 160) : null,
            ]);
        } catch (Throwable $error) {
            Log::warning('No se pudo registrar la auditoría.', ['accion' => $accion, 'entidad' => $entidad, 'error' => $error->getMessage()]);
        }
    }

    /**
     * Cambio en una lista (permisos de un rol, sucursales de un usuario): registra lo agregado y
     * lo quitado. No registra nada si la lista quedó igual.
     *
     * @param  array<int|string, string>  $antes  nombres legibles antes del cambio
     * @param  array<int|string, string>  $despues  nombres legibles después del cambio
     */
    public function registrarLista(string $accion, string $entidad, int|string $idEntidad, string $etiqueta, string $campo, array $antes, array $despues): void
    {
        $agregados = array_values(array_diff($despues, $antes));
        $quitados = array_values(array_diff($antes, $despues));
        if ($agregados === [] && $quitados === []) {
            return;
        }
        sort($agregados);
        sort($quitados);
        $partes = array_filter([$agregados ? 'agregó '.count($agregados) : null, $quitados ? 'quitó '.count($quitados) : null]);
        $this->registrar($accion, $entidad, $idEntidad, "Cambió {$campo} de {$etiqueta}: ".implode(' y ', $partes), [
            $campo => ['antes' => array_values($antes), 'despues' => array_values($despues)],
            'agregados' => ['antes' => null, 'despues' => $agregados],
            'quitados' => ['antes' => $quitados, 'despues' => null],
        ]);
    }

    /**
     * Diferencias legibles entre dos estados de un registro, sin campos técnicos y con los
     * sensibles ocultos. Devuelve null si no hubo cambios reales.
     *
     * @return array<string, array{antes: mixed, despues: mixed}>|null
     */
    public static function diferencias(array $antes, array $despues): ?array
    {
        $cambios = [];
        foreach (array_unique([...array_keys($antes), ...array_keys($despues)]) as $campo) {
            if (in_array($campo, self::IGNORADOS, true)) {
                continue;
            }
            $previo = $antes[$campo] ?? null;
            $nuevo = $despues[$campo] ?? null;
            if (self::normalizar($previo) === self::normalizar($nuevo)) {
                continue;
            }
            $cambios[$campo] = preg_match(self::SENSIBLES, $campo)
                ? ['antes' => $previo === null ? null : '[oculto]', 'despues' => $nuevo === null ? null : '[oculto]']
                : ['antes' => self::valor($previo), 'despues' => self::valor($nuevo)];
        }

        return $cambios === [] ? null : $cambios;
    }

    private static function normalizar(mixed $valor): string
    {
        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }
        if (is_numeric($valor)) {
            return rtrim(rtrim(number_format((float) $valor, 6, '.', ''), '0'), '.');
        }

        return is_scalar($valor) || $valor === null ? (string) $valor : json_encode($valor);
    }

    private static function valor(mixed $valor): mixed
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Y-m-d H:i:s');
        }
        if (is_string($valor) && mb_strlen($valor) > 500) {
            return mb_substr($valor, 0, 500).'…';
        }

        return is_scalar($valor) || $valor === null ? $valor : json_decode(json_encode($valor), true);
    }

    private function sucursal(User $usuario): ?int
    {
        try {
            return $usuario->idSucursalActiva();
        } catch (Throwable) {
            return $usuario->id_sucursal;
        }
    }
}
