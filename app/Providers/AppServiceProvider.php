<?php

namespace App\Providers;

use App\Listeners\AuditarSesiones;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Auditoría de sesiones: quién entra, quién sale y los intentos fallidos.
        Event::listen(Login::class, [AuditarSesiones::class, 'inicio']);
        Event::listen(Logout::class, [AuditarSesiones::class, 'cierre']);
        Event::listen(Failed::class, [AuditarSesiones::class, 'fallido']);
    }
}
