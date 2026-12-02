import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage, usePoll } from '@inertiajs/react';
import { History, LogOut, Monitor, Smartphone, UserRound } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {
    Badge, Button, Card, Dialog, EmptyState, Field, Input, PageHeader, PaginacionServidor, SearchInput, Select, Table, TBody, Td, Th, THead, Tr, confirmar, cx, toast,
} from '@/Components/ui';

const ACCIONES = {
    CREAR: { etiqueta: 'Creó', tono: 'success' },
    ACTUALIZAR: { etiqueta: 'Modificó', tono: 'brand' },
    ELIMINAR: { etiqueta: 'Eliminó', tono: 'danger' },
    PERMISOS: { etiqueta: 'Permisos', tono: 'warning' },
    INICIO_SESION: { etiqueta: 'Inicio de sesión', tono: 'neutral' },
    CIERRE_SESION: { etiqueta: 'Cierre de sesión', tono: 'neutral' },
    ACCESO_FALLIDO: { etiqueta: 'Acceso fallido', tono: 'danger' },
    SESION_CERRADA: { etiqueta: 'Sesión cerrada', tono: 'warning' },
};

const fechaHora = (iso) => (iso ? new Date(iso).toLocaleString('es-PE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) : '—');

function haceCuanto(iso) {
    const minutos = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    if (minutos < 1) return 'ahora';
    if (minutos < 60) return `hace ${minutos} min`;
    const horas = Math.floor(minutos / 60);
    return `hace ${horas} h ${String(minutos % 60).padStart(2, '0')} min`;
}

const valorLegible = (valor) => {
    if (valor === null || valor === undefined || valor === '') return '—';
    if (valor === true) return 'Sí';
    if (valor === false) return 'No';
    if (Array.isArray(valor)) return valor.length ? valor.join(', ') : '—';
    if (typeof valor === 'object') return JSON.stringify(valor);
    return String(valor);
};

const iniciales = (nombre = '') => nombre.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]?.toUpperCase()).join('') || '?';

/**
 * Auditoría del sistema: quién está conectado ahora y qué cambios hizo cada persona.
 * El historial es de solo lectura y la base de datos impide editarlo o borrarlo.
 */
export default function Auditoria({ registros, filtros, sesiones = [], usuarios = [], entidades = [], acciones = [], puedeCerrarSesiones = false }) {
    const { flash = {} } = usePage().props;
    const [pestana, setPestana] = useState('conectados');
    const [detalle, setDetalle] = useState(null);
    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const primera = useRef(true);
    // La lista de conectados se actualiza sola cada 30 s mientras la pantalla está abierta.
    usePoll(30000, { only: ['sesiones'] });

    useEffect(() => { if (flash.success) toast.success(flash.success); }, [flash.success]);

    const filtrar = (cambios) => router.get('/auditoria', Object.fromEntries(Object.entries({ ...filtros, ...cambios }).filter(([, v]) => v !== null && v !== '')), {
        preserveState: true, preserveScroll: true, replace: true, only: ['registros', 'filtros'],
    });

    useEffect(() => {
        if (primera.current) { primera.current = false; return undefined; }
        const espera = setTimeout(() => filtrar({ buscar: buscar || null }), 350);
        return () => clearTimeout(espera);
    }, [buscar]); // eslint-disable-line react-hooks/exhaustive-deps

    const enLinea = sesiones.filter((s) => s.en_linea);
    const personasEnLinea = new Set(enLinea.map((s) => s.id_usuario)).size;

    const cerrarSesion = async (sesion) => {
        const ok = await confirmar({
            tono: 'warning',
            titulo: `Cerrar la sesión de ${sesion.nombres}`,
            mensaje: `Se cerrará su sesión en ${sesion.dispositivo}. Tendrá que volver a iniciar sesión. Queda registrado en la auditoría.`,
            confirmar: 'Cerrar sesión',
        });
        if (!ok) return;
        router.delete(`/auditoria/sesiones/${sesion.clave}`, {
            preserveScroll: true,
            onError: (errores) => toast.error('No se pudo cerrar', Object.values(errores)[0]),
        });
    };

    return (
        <AuthenticatedLayout header="Auditoría">
            <Head title="Auditoría" />
            <div className="space-y-4">
                <PageHeader title="Auditoría" icon={History}
                    description="Quién está conectado y qué cambios hizo cada persona. El historial no se puede editar ni borrar." />

                <div className="flex gap-1 border-b border-slate-200" role="tablist">
                    {[['conectados', `Conectados ahora (${personasEnLinea})`], ['historial', 'Historial de cambios']].map(([clave, etiqueta]) => (
                        <button key={clave} type="button" role="tab" aria-selected={pestana === clave} onClick={() => setPestana(clave)}
                            className={cx('min-h-11 border-b-2 px-4 text-sm font-medium', pestana === clave ? 'border-brand text-brand-ink' : 'border-transparent text-slate-500 hover:text-slate-800')}>
                            {etiqueta}
                        </button>
                    ))}
                </div>

                {pestana === 'conectados' ? (
                    <Card className="overflow-hidden">
                        {sesiones.length === 0 ? (
                            <EmptyState icon={UserRound} title="Nadie conectado" description="Aquí aparecen las sesiones abiertas en el sistema." />
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {sesiones.map((s) => {
                                    const movil = /Android|iPhone|iPad/.test(s.dispositivo);
                                    const Icono = movil ? Smartphone : Monitor;
                                    return (
                                        <li key={s.clave} className="flex flex-wrap items-center gap-3 px-4 py-3">
                                            <span className="relative grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-semibold text-brand-ink">
                                                {iniciales(s.nombres)}
                                                <span className={cx('absolute -right-0.5 -bottom-0.5 h-3.5 w-3.5 rounded-full ring-2 ring-white', s.en_linea ? 'bg-emerald-500' : 'bg-slate-300')}
                                                    aria-label={s.en_linea ? 'En línea' : 'Inactivo'} />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900">
                                                    {s.nombres}
                                                    {s.actual && <Badge tone="brand">Tu sesión</Badge>}
                                                </p>
                                                <p className="text-xs text-slate-500">{[s.rol, s.sucursal].filter(Boolean).join(' · ')}</p>
                                                <p className="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                                                    <Icono className="h-3.5 w-3.5" aria-hidden="true" />{s.dispositivo}{s.ip ? ` · ${s.ip}` : ''}
                                                </p>
                                            </div>
                                            <div className="flex items-center gap-3">
                                                <span className={cx('text-xs font-medium', s.en_linea ? 'text-emerald-700' : 'text-slate-500')}>
                                                    {s.en_linea ? 'En línea' : `Inactivo ${haceCuanto(s.ultima_actividad)}`}
                                                </span>
                                                {puedeCerrarSesiones && !s.actual && (
                                                    <Button size="sm" variant="secondary" icon={LogOut} onClick={() => cerrarSesion(s)}>Cerrar sesión</Button>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Card>
                ) : (
                    <Card className="overflow-hidden">
                        <div className="grid gap-2 border-b border-slate-100 p-3 sm:grid-cols-2 sm:p-4 xl:grid-cols-7">
                            <SearchInput value={buscar} onChange={setBuscar} placeholder="Buscar en la descripción…" className="sm:col-span-2 xl:col-span-2" />
                            <Select value={filtros.usuario ?? ''} onChange={(e) => filtrar({ usuario: e.target.value || null })} aria-label="Usuario">
                                <option value="">Todos los usuarios</option>
                                {usuarios.map((u) => <option key={u.id_usuario} value={u.id_usuario}>{u.nombres}</option>)}
                            </Select>
                            <Select value={filtros.accion ?? ''} onChange={(e) => filtrar({ accion: e.target.value || null })} aria-label="Acción">
                                <option value="">Todas las acciones</option>
                                {acciones.map((a) => <option key={a} value={a}>{ACCIONES[a]?.etiqueta ?? a}</option>)}
                            </Select>
                            <Select value={filtros.entidad ?? ''} onChange={(e) => filtrar({ entidad: e.target.value || null })} aria-label="Qué se cambió">
                                <option value="">Todo</option>
                                {entidades.map((e) => <option key={e} value={e}>{e}</option>)}
                            </Select>
                            <div className="grid grid-cols-2 gap-2 sm:col-span-2 xl:col-span-2">
                                <Input type="date" value={filtros.desde ?? ''} onChange={(e) => filtrar({ desde: e.target.value || null })} aria-label="Desde" />
                                <Input type="date" value={filtros.hasta ?? ''} onChange={(e) => filtrar({ hasta: e.target.value || null })} aria-label="Hasta" />
                            </div>
                        </div>

                        {registros.data.length === 0 ? (
                            <EmptyState icon={History} title="Sin registros" description="No hay cambios que coincidan con los filtros." />
                        ) : (
                            <>
                                {/* Celular: tarjetas. Escritorio: tabla. */}
                                <ul className="divide-y divide-slate-100 lg:hidden">
                                    {registros.data.map((r) => (
                                        <li key={r.id}>
                                            <button type="button" onClick={() => setDetalle(r)} className="w-full px-4 py-3 text-left hover:bg-slate-50">
                                                <span className="flex items-center justify-between gap-2">
                                                    <Badge tone={ACCIONES[r.accion]?.tono ?? 'neutral'}>{ACCIONES[r.accion]?.etiqueta ?? r.accion}</Badge>
                                                    <span className="font-mono text-xs text-slate-500 tabular-nums">{fechaHora(r.ocurrido_en)}</span>
                                                </span>
                                                <span className="mt-1 block text-sm text-slate-900">{r.descripcion}</span>
                                                <span className="block text-xs text-slate-500">{[r.usuario, r.sucursal].filter(Boolean).join(' · ')}</span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                                <div className="hidden overflow-x-auto lg:block">
                                    <Table>
                                        <THead><Th>Fecha y hora</Th><Th>Usuario</Th><Th>Acción</Th><Th>Descripción</Th><Th>Origen</Th></THead>
                                        <TBody>
                                            {registros.data.map((r) => (
                                                <Tr key={r.id} className="cursor-pointer hover:bg-slate-50" onClick={() => setDetalle(r)}>
                                                    <Td className="whitespace-nowrap font-mono text-xs tabular-nums">{fechaHora(r.ocurrido_en)}</Td>
                                                    <Td><span className="block text-sm font-medium">{r.usuario}</span><span className="text-xs text-slate-500">{r.sucursal}</span></Td>
                                                    <Td><Badge tone={ACCIONES[r.accion]?.tono ?? 'neutral'}>{ACCIONES[r.accion]?.etiqueta ?? r.accion}</Badge></Td>
                                                    <Td className="max-w-md text-sm">{r.descripcion}{r.cambios && <span className="ml-1 text-xs text-brand-ink">· ver cambios</span>}</Td>
                                                    <Td className="text-xs text-slate-500">{r.dispositivo ?? '—'}{r.ip ? <span className="block font-mono">{r.ip}</span> : null}</Td>
                                                </Tr>
                                            ))}
                                        </TBody>
                                    </Table>
                                </div>
                            </>
                        )}
                        <PaginacionServidor paginador={registros} entidad="registros" />
                    </Card>
                )}
            </div>

            <Dialog open={Boolean(detalle)} onClose={() => setDetalle(null)} title={detalle?.descripcion} size="lg">
                {detalle && (
                    <div className="space-y-4 p-5">
                        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                            <div><dt className="text-xs text-slate-500">Fecha y hora</dt><dd className="font-mono tabular-nums">{fechaHora(detalle.ocurrido_en)}</dd></div>
                            <div><dt className="text-xs text-slate-500">Usuario</dt><dd>{detalle.usuario}</dd></div>
                            <div><dt className="text-xs text-slate-500">Sucursal</dt><dd>{detalle.sucursal ?? '—'}</dd></div>
                            <div><dt className="text-xs text-slate-500">Origen</dt><dd>{detalle.dispositivo ?? '—'}{detalle.ip ? ` · ${detalle.ip}` : ''}</dd></div>
                        </dl>
                        {detalle.cambios ? (
                            <div className="overflow-x-auto rounded-xl ring-1 ring-slate-200">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-left text-xs text-slate-500"><tr><th className="px-3 py-2">Campo</th><th className="px-3 py-2">Antes</th><th className="px-3 py-2">Después</th></tr></thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {Object.entries(detalle.cambios).map(([campo, valor]) => (
                                            <tr key={campo}>
                                                <td className="px-3 py-2 font-medium text-slate-700">{campo.replaceAll('_', ' ')}</td>
                                                <td className="px-3 py-2 text-rose-700">{valorLegible(valor?.antes)}</td>
                                                <td className="px-3 py-2 text-emerald-700">{valorLegible(valor?.despues)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500">Este registro no tiene campos modificados.</p>
                        )}
                        <p className="text-xs text-slate-400">Registro #{detalle.id}{detalle.id_entidad ? ` · ${detalle.entidad} #${detalle.id_entidad}` : ''}</p>
                    </div>
                )}
            </Dialog>
        </AuthenticatedLayout>
    );
}
