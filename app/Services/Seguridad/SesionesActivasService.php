<?php

namespace App\Services\Seguridad;

use App\Models\Auditoria;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Usuarios conectados según la tabla `sessions` de Laravel (SESSION_DRIVER=database): no
 * necesita tabla propia y refleja exactamente las sesiones vigentes.
 *
 * - En línea: actividad en los últimos 5 minutos. Inactiva: dentro del tiempo de sesión.
 * - Cerrar una sesión borra su fila: esa persona debe volver a iniciar sesión (útil ante un
 *   celular perdido o un turno que quedó abierto). Nunca se cierra la sesión propia desde aquí.
 */
class SesionesActivasService
{
    public const MINUTOS_EN_LINEA = 5;

    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    /**
     * @param  array<int>|null  $sucursales  null = todas (Administrador General)
     * @return array<int, array<string, mixed>>
     */
    public function listar(?string $sesionActual, ?array $sucursales = null): array
    {
        $ahora = CarbonImmutable::now();
        $vigencia = $ahora->subMinutes((int) config('session.lifetime', 120))->getTimestamp();

        return DB::table('sessions as s')
            ->join('seguridad.usuarios as u', 'u.id_usuario', '=', 's.user_id')
            ->leftJoin('seguridad.roles as r', 'r.id_rol', '=', 'u.id_rol')
            ->leftJoin('configuracion.sucursales as su', 'su.id_sucursal', '=', 'u.id_sucursal')
            ->whereNotNull('s.user_id')
            ->where('s.last_activity', '>=', $vigencia)
            ->when($sucursales !== null, fn ($q) => $q->whereIn('u.id_sucursal', $sucursales))
            ->orderByDesc('s.last_activity')
            ->limit(300)
            ->get(['s.id', 's.user_id', 's.ip_address', 's.user_agent', 's.last_activity', 'u.nombres', 'u.email', 'r.nombre as rol', 'su.nombre as sucursal'])
            ->map(function (object $fila) use ($ahora, $sesionActual): array {
                $ultima = CarbonImmutable::createFromTimestamp((int) $fila->last_activity);

                return [
                    // El id real de la sesión no viaja al navegador: se usa una huella para cerrarla.
                    'clave' => self::huella($fila->id),
                    'id_usuario' => (int) $fila->user_id,
                    'nombres' => $fila->nombres,
                    'email' => $fila->email,
                    'rol' => $fila->rol,
                    'sucursal' => $fila->sucursal,
                    'ip' => $fila->ip_address,
                    'dispositivo' => self::dispositivo((string) $fila->user_agent),
                    'ultima_actividad' => $ultima->toIso8601String(),
                    'en_linea' => $ultima->greaterThanOrEqualTo($ahora->subMinutes(self::MINUTOS_EN_LINEA)),
                    'actual' => $sesionActual !== null && hash_equals($fila->id, $sesionActual),
                ];
            })->all();
    }

    /** Cierra una sesión de otra persona. La clave es la huella que devuelve listar(). */
    public function cerrar(string $clave, ?string $sesionActual, User $actor, ?array $sucursales = null): void
    {
        $sesion = DB::table('sessions as s')
            ->join('seguridad.usuarios as u', 'u.id_usuario', '=', 's.user_id')
            ->when($sucursales !== null, fn ($q) => $q->whereIn('u.id_sucursal', $sucursales))
            ->get(['s.id', 's.user_id', 's.user_agent', 'u.nombres'])
            ->first(fn (object $fila) => hash_equals(self::huella($fila->id), $clave));
        if (! $sesion) {
            throw new DomainException('La sesión ya no está activa.');
        }
        if ($sesionActual !== null && hash_equals($sesion->id, $sesionActual)) {
            throw new DomainException('No puedes cerrar tu propia sesión desde aquí: usa «Cerrar sesión».');
        }

        DB::table('sessions')->where('id', $sesion->id)->delete();
        $this->auditoria->registrar(Auditoria::SESION_CERRADA, 'Sesión', $sesion->user_id,
            "Cerró la sesión de «{$sesion->nombres}» en ".self::dispositivo((string) $sesion->user_agent), null, $actor);
    }

    public static function huella(string $idSesion): string
    {
        return hash_hmac('sha256', $idSesion, (string) config('app.key'));
    }

    /** "Chrome en Android", "Safari en iPhone", "Edge en Windows"… sin dependencias externas. */
    public static function dispositivo(string $agente): string
    {
        if ($agente === '') {
            return 'Dispositivo desconocido';
        }
        $sistema = match (true) {
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'iPhone') => 'iPhone',
            str_contains($agente, 'iPad') => 'iPad',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Mac OS') => 'Mac',
            str_contains($agente, 'Linux') => 'Linux',
            default => 'otro sistema',
        };
        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agente, 'OPR/') => 'Opera',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            default => 'Navegador',
        };

        return "{$navegador} en {$sistema}";
    }
}
