<?php

namespace Tests\Feature;

use App\Http\Controllers\Seguridad\RolController;
use App\Models\Auditoria;
use App\Models\Producto;
use App\Models\Restaurante\Mesa;
use App\Models\Rol;
use App\Models\User;
use App\Services\Restaurante\PrecioSucursalService;
use App\Services\Seguridad\SesionesActivasService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Restaurante\PreparaOperacionRestaurante;
use Tests\TestCase;

/** Auditoría: quién está conectado y qué cambió cada persona, sin guardar secretos. */
class AuditoriaTest extends TestCase
{
    use PreparaOperacionRestaurante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararOperacionRestaurante();
        DB::statement('CREATE TABLE seguridad.auditoria (id_auditoria INTEGER PRIMARY KEY, ocurrido_en DATETIME, id_usuario INTEGER NULL, nombre_usuario TEXT NULL, id_sucursal INTEGER NULL, accion TEXT, entidad TEXT, id_entidad TEXT NULL, descripcion TEXT, cambios TEXT NULL, ip TEXT NULL, dispositivo TEXT NULL, ruta TEXT NULL)');
        DB::statement('CREATE TABLE sessions (id TEXT PRIMARY KEY, user_id INTEGER NULL, ip_address TEXT NULL, user_agent TEXT NULL, payload TEXT, last_activity INTEGER)');
        DB::statement('ALTER TABLE seguridad.usuarios ADD COLUMN pin_cajero TEXT NULL');
        DB::statement('ALTER TABLE seguridad.permisos ADD COLUMN nombre TEXT NULL');
        DB::table('seguridad.permisos')->insert([['id_permiso' => 50, 'codigo' => 'auditoria.ver'], ['id_permiso' => 51, 'codigo' => 'sesiones.cerrar']]);
    }

    private function ultimo(): Auditoria
    {
        return Auditoria::query()->latest('id_auditoria')->firstOrFail();
    }

    public function test_un_cambio_registra_quien_y_el_antes_y_despues(): void
    {
        $this->actingAs(User::findOrFail(10));
        Producto::findOrFail(1)->update(['nombre' => 'Lomo saltado especial']);

        $registro = $this->ultimo();
        $this->assertSame(Auditoria::ACTUALIZAR, $registro->accion);
        $this->assertSame('Producto', $registro->entidad);
        $this->assertSame('1', $registro->id_entidad);
        $this->assertSame('Ana', $registro->nombre_usuario);
        $this->assertSame(['antes' => 'Lomo saltado', 'despues' => 'Lomo saltado especial'], $registro->cambios['nombre']);
        $this->assertStringContainsString('Modificó producto «Lomo saltado especial»', $registro->descripcion);
    }

    public function test_nunca_guarda_contrasenas_ni_pin(): void
    {
        $this->actingAs(User::findOrFail(10));
        User::findOrFail(20)->update(['pin_cajero' => '4321', 'nombres' => 'Leo cajero']);

        $cambios = $this->ultimo()->cambios;
        $this->assertSame('[oculto]', $cambios['pin_cajero']['despues']);
        $this->assertSame('Leo cajero', $cambios['nombres']['despues']);
        $this->assertStringNotContainsString('4321', json_encode($cambios));
    }

    public function test_la_mesa_ocupada_o_libre_no_es_un_cambio_de_configuracion(): void
    {
        $this->actingAs(User::findOrFail(10));
        Mesa::findOrFail(1)->update(['estado' => 'OCUPADA']);
        $this->assertSame(0, Auditoria::query()->count());

        Mesa::findOrFail(1)->update(['codigo' => 'M01']);
        $this->assertSame(['antes' => 'M1', 'despues' => 'M01'], $this->ultimo()->cambios['codigo']);
    }

    public function test_precio_por_sucursal_y_permisos_de_rol_quedan_registrados(): void
    {
        $this->actingAs(User::findOrFail(10));
        app(PrecioSucursalService::class)->fijar(2, 1, 6.5, true);
        $precio = $this->ultimo();
        $this->assertSame('Precio por sucursal', $precio->entidad);
        $this->assertSame(['antes' => 'Precio general', 'despues' => 'S/ 6.50'], $precio->cambios['precio']);

        DB::table('seguridad.permisos')->where('id_permiso', 50)->update(['nombre' => 'Ver auditoría']);
        DB::statement("UPDATE seguridad.permisos SET nombre = codigo WHERE nombre IS NULL");
        RolController::sincronizarPermisos(Rol::findOrFail(2), [1, 50]);
        $permisos = $this->ultimo();
        $this->assertSame(Auditoria::PERMISOS, $permisos->accion);
        $this->assertSame(['Ver auditoría'], $permisos->cambios['agregados']['despues']);
    }

    public function test_inicio_de_sesion_e_intento_fallido(): void
    {
        event(new Login('web', User::findOrFail(20), false));
        $this->assertSame(Auditoria::INICIO_SESION, $this->ultimo()->accion);
        $this->assertSame(20, $this->ultimo()->id_usuario);

        event(new Failed('web', null, ['email' => 'intruso@correo.test', 'password' => 'secreta']));
        $fallo = $this->ultimo();
        $this->assertSame(Auditoria::ACCESO_FALLIDO, $fallo->accion);
        $this->assertStringContainsString('intruso@correo.test', $fallo->descripcion);
        $this->assertStringNotContainsString('secreta', json_encode($fallo->toArray()));
    }

    public function test_pantalla_muestra_conectados_y_permite_cerrar_otra_sesion(): void
    {
        $agente = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36';
        DB::table('sessions')->insert([
            ['id' => 'sesion-del-mozo', 'user_id' => 30, 'ip_address' => '10.0.0.5', 'user_agent' => $agente, 'payload' => '', 'last_activity' => now()->getTimestamp()],
            ['id' => 'sesion-vencida', 'user_id' => 20, 'ip_address' => null, 'user_agent' => '', 'payload' => '', 'last_activity' => now()->subDay()->getTimestamp()],
        ]);
        $admin = User::findOrFail(10);

        $this->actingAs($admin)->get('/auditoria')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Seguridad/Auditoria')
            ->has('sesiones', 1)
            ->where('sesiones.0.nombres', 'Luis')
            ->where('sesiones.0.dispositivo', 'Chrome en Android')
            ->where('sesiones.0.en_linea', true));

        $this->actingAs($admin)->delete('/auditoria/sesiones/'.SesionesActivasService::huella('sesion-del-mozo'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-del-mozo']);
        $this->assertSame(Auditoria::SESION_CERRADA, $this->ultimo()->accion);
    }

    public function test_sin_permiso_no_se_ve_y_cada_sede_ve_lo_suyo(): void
    {
        $this->actingAs(User::findOrFail(30))->get('/auditoria')->assertForbidden();

        DB::table('seguridad.rol_permisos')->insert(['id_rol' => 2, 'id_permiso' => 50]);
        DB::table('seguridad.auditoria')->insert([
            ['ocurrido_en' => now(), 'id_sucursal' => 1, 'accion' => 'ACTUALIZAR', 'entidad' => 'Producto', 'descripcion' => 'En Centro'],
            ['ocurrido_en' => now(), 'id_sucursal' => 2, 'accion' => 'ACTUALIZAR', 'entidad' => 'Producto', 'descripcion' => 'En Norte'],
        ]);
        $this->actingAs(User::findOrFail(20))->get('/auditoria')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('registros.data', fn ($filas) => collect($filas)->pluck('descripcion')->all() === ['En Centro'])
            ->where('puedeCerrarSesiones', false));
    }
}
