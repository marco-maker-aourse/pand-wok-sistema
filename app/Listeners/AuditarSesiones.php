<?php

namespace App\Listeners;

use App\Models\Auditoria;
use App\Models\User;
use App\Services\Seguridad\RegistrarAuditoria;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** Inicios y cierres de sesión, e intentos fallidos, en el historial de auditoría. */
class AuditarSesiones
{
    public function __construct(private readonly RegistrarAuditoria $auditoria) {}

    public function inicio(Login $evento): void
    {
        if ($evento->user instanceof User) {
            $this->auditoria->registrar(Auditoria::INICIO_SESION, 'Sesión', $evento->user->id_usuario, 'Inició sesión', null, $evento->user);
        }
    }

    public function cierre(Logout $evento): void
    {
        if ($evento->user instanceof User) {
            $this->auditoria->registrar(Auditoria::CIERRE_SESION, 'Sesión', $evento->user->id_usuario, 'Cerró sesión', null, $evento->user);
        }
    }

    /** Se registra el correo intentado (nunca la contraseña) para detectar intentos repetidos. */
    public function fallido(Failed $evento): void
    {
        $correo = mb_substr(trim((string) ($evento->credentials['email'] ?? '')), 0, 120);
        $usuario = $evento->user instanceof User ? $evento->user : null;
        $this->auditoria->registrar(Auditoria::ACCESO_FALLIDO, 'Sesión', $usuario?->id_usuario,
            'Intento de acceso fallido'.($correo !== '' ? " con {$correo}" : ''), null, $usuario);
    }
}
