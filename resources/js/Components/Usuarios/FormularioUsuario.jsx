import { useEffect, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { BadgeCheck, Eye, EyeOff, Info, KeyRound, Loader2, Lock, Pencil, Search, UserRoundCheck } from 'lucide-react';
import { Button, CheckboxField, Dialog, Field, Input, Select, cx, toast } from '@/Components/ui';
import SucursalesAdicionales from './SucursalesAdicionales';

const esDni = (tipo) => String(tipo?.codigo_sunat) === '1';
const tipoDni = (tiposDocumento) => tiposDocumento.find(esDni) ?? tiposDocumento[0];

const vacio = (roles, sucursales, tiposDocumento) => ({
    nombres: '', email: '', password: '', password_confirmation: '', pin_cajero: '', pin_cajero_confirmation: '',
    id_rol: roles[0]?.id_rol ?? '', id_sucursal: sucursales[0]?.id_sucursal ?? '', sucursales_adicionales: [],
    id_tipo_documento: tipoDni(tiposDocumento)?.id_tipo_documento ?? '', num_documento: '', estado: true,
});

/** Validación previa al envío (el servidor vuelve a validar). Devuelve { campo: mensaje }. */
function validar(data, editando, tipoDocumento) {
    const errores = {};
    const documento = String(data.num_documento || '').trim();
    if (!documento) errores.num_documento = esDni(tipoDocumento) ? 'Escribe el DNI.' : 'Escribe el número de documento.';
    else if (tipoDocumento?.longitud_exacta && documento.length !== Number(tipoDocumento.longitud_exacta)) errores.num_documento = `Debe tener ${tipoDocumento.longitud_exacta} caracteres.`;
    if (data.nombres.trim().length < 3) errores.nombres = 'Escribe nombres y apellidos (mínimo 3 caracteres).';
    if (!data.email.trim()) errores.email = 'Escribe el correo de acceso.';
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email.trim())) errores.email = 'El correo no tiene un formato válido.';
    if (!data.id_rol) errores.id_rol = 'Elige el rol.';
    if (!data.id_sucursal) errores.id_sucursal = 'Elige la sede.';
    if (!editando || data.password) {
        if (data.password.length < 8) errores.password = 'Mínimo 8 caracteres.';
        else if (data.password !== data.password_confirmation) errores.password_confirmation = 'No coincide con la contraseña.';
    }
    if (data.pin_cajero) {
        if (!/^\d{4,6}$/.test(data.pin_cajero)) errores.pin_cajero = 'De 4 a 6 dígitos.';
        else if (data.pin_cajero !== data.pin_cajero_confirmation) errores.pin_cajero_confirmation = 'No coincide con el PIN.';
    }
    return errores;
}

function Seccion({ numero, titulo, descripcion, children, className }) {
    return (
        <section className={cx('space-y-3', className)}>
            <header className="flex items-start gap-2.5">
                <span className="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-slate-900 text-[11px] font-semibold text-white">{numero}</span>
                <div className="min-w-0">
                    <h3 className="text-sm font-semibold text-slate-900">{titulo}</h3>
                    {descripcion && <p className="text-xs text-slate-500">{descripcion}</p>}
                </div>
            </header>
            {children}
        </section>
    );
}

function CampoClave({ label, value, onChange, error, hint, required, mostrar, onAlternar }) {
    return (
        <Field label={label} required={required} error={error} hint={hint}>
            <div className="relative">
                <Input type={mostrar ? 'text' : 'password'} autoComplete="new-password" className="pr-10" value={value} onChange={onChange} />
                <button type="button" onClick={onAlternar} aria-label={mostrar ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                    className="absolute inset-y-0 right-0 grid w-9 place-items-center text-slate-400 hover:text-slate-700">
                    {mostrar ? <EyeOff className="h-4 w-4" aria-hidden="true" /> : <Eye className="h-4 w-4" aria-hidden="true" />}
                </button>
            </div>
        </Field>
    );
}

/** Resultado de la consulta del DNI: verificado, ya registrado o aviso para seguir a mano. */
function EstadoDni({ consulta, onEditarExistente }) {
    if (!consulta) return null;
    if (consulta.estado === 'consultando') {
        return <p className="flex items-center gap-2 text-xs text-slate-500"><Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />Consultando RENIEC…</p>;
    }
    if (consulta.estado === 'verificado') {
        return <p className="flex items-center gap-2 text-xs font-medium text-emerald-700"><BadgeCheck className="h-4 w-4" aria-hidden="true" />Datos verificados en RENIEC.</p>;
    }
    if (consulta.estado === 'registrado') {
        const { usuario, editable } = consulta;
        return (
            <div className={cx('flex flex-col gap-3 rounded-xl p-3.5 ring-1 sm:flex-row sm:items-center', editable ? 'bg-amber-50 ring-amber-200' : 'bg-rose-50 ring-rose-200')} role="alert">
                <UserRoundCheck className={cx('h-5 w-5 shrink-0', editable ? 'text-amber-600' : 'text-rose-600')} aria-hidden="true" />
                <div className="min-w-0 flex-1 text-xs">
                    <p className={cx('font-semibold', editable ? 'text-amber-900' : 'text-rose-900')}>Este DNI ya tiene una cuenta</p>
                    <p className={editable ? 'text-amber-800' : 'text-rose-800'}>
                        <b>{usuario.nombres}</b>
                        {usuario.rol && <> · {usuario.rol}</>}
                        {usuario.sucursal && <> · {usuario.sucursal}</>}
                        {usuario.estado === false && <> · <b>inactiva</b></>}
                    </p>
                    {!editable && <p className="mt-0.5 text-rose-700">Pertenece a otra sede; pide a un administrador que la gestione.</p>}
                </div>
                {editable && <Button size="sm" variant="secondary" icon={Pencil} onClick={() => onEditarExistente(usuario)}>{usuario.estado === false ? 'Reactivar / editar' : 'Editar cuenta'}</Button>}
            </div>
        );
    }
    return <p className="flex items-start gap-2 text-xs text-amber-800"><Info className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />{consulta.mensaje}</p>;
}

/**
 * Alta y edición de una cuenta. El alta parte del DNI: se comprueba si la
 * persona ya tiene cuenta y se traen sus nombres de RENIEC; luego se
 * completan acceso, rol, sede y PIN de caja.
 */
export default function FormularioUsuario({ usuario, abierto, onCerrar, onEditarExistente, dniInicial = '', roles, sucursales, tiposDocumento, puedeGestionarPin, puedeAsignarSucursales }) {
    const editando = Boolean(usuario);
    const form = useForm(vacio(roles, sucursales, tiposDocumento));
    const { data, setData, errors, setError, clearErrors, processing } = form;
    const [consulta, setConsulta] = useState(null);
    const [nombreBloqueado, setNombreBloqueado] = useState(false);
    const [mostrarClave, setMostrarClave] = useState(false);
    const ultimaConsulta = useRef('');
    const tipoDocumento = tiposDocumento.find((t) => String(t.id_tipo_documento) === String(data.id_tipo_documento));
    const dni = esDni(tipoDocumento);
    const soloNumeros = ['1', '6'].includes(String(tipoDocumento?.codigo_sunat));
    const rolElegido = roles.find((r) => String(r.id_rol) === String(data.id_rol));
    const documentoOriginal = String(usuario?.num_documento ?? '');
    // En el alta con DNI, el resto del formulario aparece tras consultar el documento.
    const identificado = editando || !dni || ['verificado', 'aviso'].includes(consulta?.estado);
    const duplicado = consulta?.estado === 'registrado';

    const consultarDni = async (numero) => {
        if (!/^\d{8}$/.test(numero) || (editando && numero === documentoOriginal)) return;
        ultimaConsulta.current = numero;
        setConsulta({ estado: 'consultando' });
        try {
            const url = window.route ? route('usuarios.consultar-documento') : '/usuarios/consultar-documento';
            const { data: respuesta } = await axios.post(url, { documento: numero });
            if (ultimaConsulta.current !== numero) return;
            if (respuesta.registrado) {
                setConsulta({ estado: 'registrado', usuario: respuesta.usuario, editable: respuesta.editable });
            } else if (respuesta.persona?.nombres) {
                setData((prev) => ({ ...prev, nombres: respuesta.persona.nombres }));
                setNombreBloqueado(true);
                clearErrors('num_documento', 'nombres');
                setConsulta({ estado: 'verificado' });
            } else {
                setNombreBloqueado(false);
                setConsulta({ estado: 'aviso', mensaje: respuesta.aviso || 'No se obtuvieron datos. Escribe los nombres a mano.' });
            }
        } catch (error) {
            if (ultimaConsulta.current !== numero) return;
            const mensaje = error.response?.status === 429
                ? 'Demasiadas consultas seguidas. Espera un momento o escribe los nombres a mano.'
                : error.response?.data?.message || 'No se pudo consultar el DNI. Escribe los nombres a mano.';
            setConsulta({ estado: 'aviso', mensaje });
        }
    };

    useEffect(() => {
        if (!abierto) return;
        clearErrors();
        setMostrarClave(false);
        setNombreBloqueado(false);
        setConsulta(null);
        ultimaConsulta.current = '';
        if (usuario) {
            setData({
                ...vacio(roles, sucursales, tiposDocumento),
                nombres: (usuario.nombres || '').toUpperCase(),
                email: usuario.email || '',
                id_rol: usuario.id_rol ?? roles[0]?.id_rol ?? '',
                id_sucursal: usuario.id_sucursal ?? '',
                sucursales_adicionales: (usuario.sucursales_adicionales ?? []).map((s) => s.id_sucursal),
                id_tipo_documento: usuario.id_tipo_documento ?? '',
                num_documento: usuario.num_documento ?? '',
                estado: Boolean(usuario.estado ?? true),
            });
        } else {
            const inicial = /^\d{8}$/.test(dniInicial) ? dniInicial : '';
            setData({ ...vacio(roles, sucursales, tiposDocumento), num_documento: inicial });
            if (inicial) consultarDni(inicial);
        }
    }, [abierto, usuario]); // eslint-disable-line react-hooks/exhaustive-deps

    const cambiarDocumento = (valor) => {
        const maximo = Number(tipoDocumento?.longitud_exacta) || 15;
        const numero = (soloNumeros ? valor.replace(/\D/g, '') : valor.toUpperCase().replace(/\s/g, '')).slice(0, maximo);
        setData('num_documento', numero);
        clearErrors('num_documento');
        if (dni && numero !== ultimaConsulta.current) {
            ultimaConsulta.current = '';
            setConsulta(null);
            if (nombreBloqueado && !editando) {
                setNombreBloqueado(false);
                setData((prev) => ({ ...prev, num_documento: numero, nombres: '' }));
            }
            // Al completar los 8 dígitos se consulta sola, sin tener que pulsar el botón.
            if (numero.length === 8) consultarDni(numero);
        }
    };

    const cambiarTipo = (id) => {
        setData((prev) => ({ ...prev, id_tipo_documento: id, num_documento: editando ? prev.num_documento : '' }));
        setConsulta(null);
        setNombreBloqueado(false);
        ultimaConsulta.current = '';
    };

    const guardar = (e) => {
        e.preventDefault();
        if (duplicado) {
            toast.warning('DNI ya registrado', 'Edita la cuenta existente en lugar de crear otra.');
            return;
        }
        const errores = validar(data, editando, tipoDocumento);
        clearErrors();
        if (Object.keys(errores).length) {
            setError(errores);
            return;
        }
        // Solo un administrador envía accesos a sucursales; para el resto el servidor los conserva.
        form.transform(({ sucursales_adicionales: adicionales, ...datos }) => (puedeAsignarSucursales
            ? { ...datos, sucursales_adicionales: adicionales.filter((id) => String(id) !== String(datos.id_sucursal)) }
            : datos));
        const opciones = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editando ? 'Usuario actualizado' : 'Usuario creado', data.nombres);
                onCerrar();
            },
            onError: () => toast.error('Revisa los datos del usuario'),
        };
        if (editando) form.put(window.route ? route('usuarios.update', usuario.id_usuario) : `/usuarios/${usuario.id_usuario}`, opciones);
        else form.post(window.route ? route('usuarios.store') : '/usuarios', opciones);
    };

    const errorAdicionales = errors.sucursales_adicionales ?? Object.entries(errors).find(([campo]) => campo.startsWith('sucursales_adicionales.'))?.[1];
    const puedeConsultar = dni && /^\d{8}$/.test(data.num_documento) && !(editando && data.num_documento === documentoOriginal);

    return (
        <Dialog open={abierto} onClose={processing ? () => {} : onCerrar} size="lg"
            title={editando ? 'Editar usuario' : 'Nuevo usuario'}
            description={editando ? usuario.nombres : 'Empieza por el DNI: verificamos la identidad en RENIEC y que no tenga cuenta.'}
            footer={<><Button variant="secondary" onClick={onCerrar} disabled={processing}>Cancelar</Button>
                <Button type="submit" form="formulario-usuario" loading={processing} disabled={duplicado || !identificado || consulta?.estado === 'consultando'}>{editando ? 'Guardar cambios' : 'Crear usuario'}</Button></>}>
            <form id="formulario-usuario" onSubmit={guardar} className="divide-y divide-slate-100" noValidate>
                <Seccion numero={1} titulo="Identificación" descripcion={dni ? 'Con 8 dígitos se consulta RENIEC automáticamente.' : 'Documento de identidad del trabajador.'} className="p-5">
                    <div className="grid gap-3 sm:grid-cols-[10rem_minmax(0,1fr)]">
                        <Field label="Tipo" error={errors.id_tipo_documento}>
                            <Select value={data.id_tipo_documento} onChange={(e) => cambiarTipo(e.target.value)}>
                                {tiposDocumento.map((d) => <option key={d.id_tipo_documento} value={d.id_tipo_documento}>{d.nombre}</option>)}
                            </Select>
                        </Field>
                        <Field label={dni ? 'DNI' : 'Número'} required error={errors.num_documento} htmlFor="usuario-documento"
                            hint={tipoDocumento?.longitud_exacta ? `${tipoDocumento.longitud_exacta} ${soloNumeros ? 'dígitos' : 'caracteres'}.` : undefined}>
                            <div className="flex gap-2">
                                <Input id="usuario-documento" autoFocus={!editando} className="h-10 font-mono text-base tracking-widest" inputMode={soloNumeros ? 'numeric' : 'text'}
                                    placeholder={dni ? '00000000' : ''} value={data.num_documento} aria-invalid={errors.num_documento ? true : undefined}
                                    onChange={(e) => cambiarDocumento(e.target.value)}
                                    onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); if (puedeConsultar) consultarDni(data.num_documento); } }} />
                                {dni && (
                                    <Button variant="secondary" className="h-10" icon={Search} loading={consulta?.estado === 'consultando'} disabled={!puedeConsultar}
                                        onClick={() => consultarDni(data.num_documento)}>RENIEC</Button>
                                )}
                            </div>
                        </Field>
                    </div>
                    <EstadoDni consulta={consulta} onEditarExistente={onEditarExistente} />
                    {identificado && !duplicado && (
                        <Field label="Nombres y apellidos" required error={errors.nombres}
                            hint={nombreBloqueado ? 'Tomado de RENIEC.' : undefined}>
                            <div className="flex gap-2">
                                <Input className={cx('uppercase', nombreBloqueado && 'bg-slate-50 text-slate-700')} readOnly={nombreBloqueado} value={data.nombres}
                                    onChange={(e) => setData('nombres', e.target.value.toUpperCase())} />
                                {nombreBloqueado && <Button variant="ghost" icon={Pencil} onClick={() => setNombreBloqueado(false)} aria-label="Corregir nombres a mano">Corregir</Button>}
                            </div>
                        </Field>
                    )}
                    {!identificado && !duplicado && consulta?.estado !== 'consultando' && (
                        <p className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2.5 text-xs text-slate-500 ring-1 ring-slate-200">
                            <Lock className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />Escribe el DNI para continuar con el resto de datos.
                        </p>
                    )}
                </Seccion>

                {identificado && !duplicado && (
                    <>
                        <Seccion numero={2} titulo="Acceso al sistema" descripcion="Correo y contraseña con los que inicia sesión." className="p-5">
                            <Field label="Correo de acceso" required error={errors.email}>
                                <Input type="email" autoComplete="off" placeholder="nombre@restaurante.pe" value={data.email} onChange={(e) => setData('email', e.target.value.toLowerCase().trim())} />
                            </Field>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <CampoClave label={editando ? 'Nueva contraseña' : 'Contraseña'} required={!editando} error={errors.password}
                                    hint={editando ? 'Déjala vacía para no cambiarla.' : 'Mínimo 8 caracteres.'}
                                    value={data.password} onChange={(e) => setData('password', e.target.value)} mostrar={mostrarClave} onAlternar={() => setMostrarClave((v) => !v)} />
                                <CampoClave label="Confirmar contraseña" required={!editando || Boolean(data.password)} error={errors.password_confirmation}
                                    value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} mostrar={mostrarClave} onAlternar={() => setMostrarClave((v) => !v)} />
                            </div>
                        </Seccion>

                        <Seccion numero={3} titulo="Rol y sede" descripcion="Qué puede hacer y dónde trabaja." className="p-5">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Field label="Rol" required error={errors.id_rol} hint={rolElegido?.descripcion || undefined}>
                                    <Select value={data.id_rol} onChange={(e) => setData('id_rol', e.target.value)}>
                                        {roles.map((r) => <option key={r.id_rol} value={r.id_rol}>{r.nombre}</option>)}
                                    </Select>
                                </Field>
                                <Field label="Sede" required error={errors.id_sucursal}>
                                    <Select value={data.id_sucursal} onChange={(e) => setData('id_sucursal', e.target.value)}>
                                        {sucursales.map((s) => <option key={s.id_sucursal} value={s.id_sucursal}>{s.nombre}</option>)}
                                    </Select>
                                </Field>
                            </div>
                            {puedeAsignarSucursales && sucursales.length > 1 && (
                                <SucursalesAdicionales sucursales={sucursales} idSede={data.id_sucursal} seleccionadas={data.sucursales_adicionales}
                                    onCambiar={(ids) => setData('sucursales_adicionales', ids)} error={errorAdicionales} />
                            )}
                        </Seccion>

                        {puedeGestionarPin && (
                            <Seccion numero={4} titulo="PIN de caja" descripcion={`Para abrir, cerrar y autorizar movimientos. ${editando ? 'Déjalo vacío para conservar el actual.' : 'Opcional.'}`} className="p-5">
                                <div className="grid gap-3 rounded-xl bg-amber-50 p-3.5 ring-1 ring-amber-200 sm:grid-cols-2">
                                    <Field label="PIN" error={errors.pin_cajero}>
                                        <Input type="password" inputMode="numeric" autoComplete="new-password" className="font-mono" placeholder="4 a 6 dígitos" value={data.pin_cajero}
                                            onChange={(e) => setData('pin_cajero', e.target.value.replace(/\D/g, '').slice(0, 6))} />
                                    </Field>
                                    <Field label="Confirmar PIN" error={errors.pin_cajero_confirmation}>
                                        <Input type="password" inputMode="numeric" autoComplete="new-password" className="font-mono" value={data.pin_cajero_confirmation}
                                            onChange={(e) => setData('pin_cajero_confirmation', e.target.value.replace(/\D/g, '').slice(0, 6))} />
                                    </Field>
                                    <p className="flex items-center gap-1.5 text-xs text-amber-800 sm:col-span-2"><KeyRound className="h-3.5 w-3.5" aria-hidden="true" />No se puede ver después de guardarlo.</p>
                                </div>
                            </Seccion>
                        )}

                        {editando && (
                            <div className="p-5">
                                <CheckboxField label="Cuenta activa" description="Puede iniciar sesión en el sistema." checked={data.estado} onChange={(valor) => setData('estado', valor)} />
                            </div>
                        )}
                    </>
                )}
            </form>
        </Dialog>
    );
}
