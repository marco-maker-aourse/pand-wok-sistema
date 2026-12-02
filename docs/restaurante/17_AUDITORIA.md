# 17 · Auditoría: usuarios conectados e historial de cambios

Pantalla **Configuración → Auditoría** (`/auditoria`), permiso `auditoria.ver`.

## Conectados ahora

Sale de la tabla `sessions` de Laravel (`SESSION_DRIVER=database`), sin tabla propia: usuario, rol,
sucursal, dispositivo («Chrome en Android»), IP y si está **en línea** (actividad en los últimos
5 minutos) o inactivo. Se actualiza sola cada 30 segundos.

Con el permiso `sesiones.cerrar` se puede **cerrar la sesión** de otra persona (celular perdido,
turno olvidado): esa persona debe volver a iniciar sesión. La sesión propia no se cierra desde aquí.
El navegador nunca recibe el id real de la sesión, solo una huella HMAC.

## Historial de cambios

Tabla `seguridad.auditoria` (migración `2026_12_03_000100_crear_auditoria`):

| Se registra | Cómo |
|---|---|
| Altas, cambios, bajas y reactivaciones de usuarios, roles, productos, presentaciones, categorías, marcas, clientes, proveedores, métodos de pago, empresa, sucursales, series, comprobantes, documentos, impresoras, terminales, grupos y opciones de carta, áreas, mesas y estaciones | Rasgo `App\Models\Concerns\Auditable` en cada modelo (antes → después por campo) |
| Permisos de un rol y sucursales de un usuario | Lo agregado y lo quitado (`RegistrarAuditoria::registrarLista`) |
| Precio por sucursal, recargo y disponibilidad de opciones por sucursal, productos agotados | En sus servicios (`PrecioSucursalService`, `OpcionesSucursalService`, `GestionarCartaService`) |
| Inicio y cierre de sesión, intentos fallidos (con el correo intentado) y sesiones cerradas | `App\Listeners\AuditarSesiones` |

Reglas:

- **Solo inserción**: un disparador de PostgreSQL rechaza `UPDATE` y `DELETE`; nadie puede editar ni
  borrar el historial, tampoco la aplicación.
- **Sin secretos**: contraseñas, PIN, tokens, claves y hashes se guardan como `[oculto]`.
- **Sin ruido**: no se registran campos técnicos (fechas de contacto de impresoras, `remember_token`)
  ni estados operativos (mesa libre/ocupada). Ventas, pedidos, caja y kardex ya tienen su propio
  rastro con usuario y fecha, por eso no se duplican aquí.
- **No bloquea la operación**: si registrar falla, se anota en el log y la venta o el cambio siguen.
- **Alcance**: los administradores ven todas las sucursales; el resto, solo las suyas.
- Lo hecho desde consola o seeders figura como «Sistema».

## Despliegue

La migración solo agrega la tabla, el disparador y los dos permisos (asignados a los roles
Administrador General y Administrador). Se aplica con el flujo manual de migraciones del workflow
(respaldo previo), como indica `10_DESPLIEGUE_AUTOMATICO.md`. Es reversible.
