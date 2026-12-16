import { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { Award, ExternalLink, Gift, History, Pencil, Plus, Search, Sparkles, Star, Trash2, Users } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, Dialog, EmptyState, Field, IconButton, Input, PageHeader, Stat, Textarea, buttonClasses, confirmar, cx, toast } from '@/Components/ui';

const numero = new Intl.NumberFormat('es-PE');
const fecha = new Intl.DateTimeFormat('es-PE', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });

const premioVacio = { nombre: '', descripcion: '', puntos: '', stock: '', orden: '', estado: true };

/** Busca al cliente por DNI/RUC, muestra su saldo y entrega premios. */
function Canje({ premios }) {
    const [documento, setDocumento] = useState('');
    const [buscando, setBuscando] = useState(false);
    const [error, setError] = useState(null);
    const [cliente, setCliente] = useState(null);
    const [canjeando, setCanjeando] = useState(null);
    const disponibles = premios.filter((p) => p.disponible);

    const buscar = async (e) => {
        e?.preventDefault();
        if (!/^(\d{8}|\d{11})$/.test(documento)) {
            setError('Escribe un DNI de 8 dígitos o un RUC de 11.');
            return;
        }
        setBuscando(true); setError(null); setCliente(null);
        try {
            const { data } = await axios.post('/fidelidad/cliente', { documento });
            setCliente(data.data);
        } catch (err) {
            setError(err.response?.data?.message || err.response?.data?.errors?.documento?.[0] || 'No se pudo buscar al cliente.');
        } finally {
            setBuscando(false);
        }
    };

    const canjear = async (premio) => {
        const ok = await confirmar({
            titulo: `¿Entregar «${premio.nombre}»?`,
            mensaje: `Se descontarán ${numero.format(premio.puntos)} puntos a ${cliente.nombre}. Le quedarán ${numero.format(cliente.puntos - premio.puntos)}.`,
            confirmar: 'Canjear y entregar',
        });
        if (!ok) return;
        setCanjeando(premio.id_premio);
        try {
            const { data } = await axios.post('/fidelidad/canjes', { id_cliente: cliente.id_cliente, id_premio: premio.id_premio });
            setCliente(data.data);
            toast.success('Premio canjeado', data.message);
            router.reload({ only: ['canjes', 'resumen', 'premios'] });
        } catch (err) {
            toast.error('No se pudo canjear', err.response?.data?.message);
        } finally {
            setCanjeando(null);
        }
    };

    return (
        <Card className="space-y-4 p-4 sm:p-5">
            <div>
                <h2 className="font-semibold text-slate-900">Canjear puntos</h2>
                <p className="text-xs text-slate-500">Busca al cliente por su documento y entrega el premio que elija.</p>
            </div>
            <form onSubmit={buscar} className="flex gap-2" noValidate>
                <Input aria-label="DNI o RUC del cliente" inputMode="numeric" className="h-10 font-mono text-base tracking-widest" placeholder="DNI o RUC" autoFocus
                    value={documento} onChange={(e) => { setDocumento(e.target.value.replace(/\D/g, '').slice(0, 11)); setError(null); }} />
                <Button type="submit" className="h-10" icon={Search} loading={buscando}>Buscar</Button>
            </form>
            {error && <p className="text-sm text-rose-700" role="alert">{error}</p>}

            {cliente && (
                <div className="space-y-4">
                    <div className="flex items-center gap-4 rounded-xl bg-amber-50 p-4 ring-1 ring-amber-200">
                        <span className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-amber-400 text-white"><Star className="h-6 w-6" aria-hidden="true" /></span>
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-semibold text-slate-900">{cliente.nombre}</p>
                            <p className="font-mono text-xs text-slate-500">{cliente.documento}</p>
                        </div>
                        <div className="text-right">
                            <p className="text-2xl font-bold tabular-nums text-amber-700">{numero.format(cliente.puntos)}</p>
                            <p className="text-xs text-amber-800">puntos</p>
                        </div>
                    </div>

                    {disponibles.length === 0 ? (
                        <p className="text-sm text-slate-500">No hay premios publicados.</p>
                    ) : (
                        <ul className="grid gap-2 sm:grid-cols-2">
                            {disponibles.map((premio) => {
                                const alcanza = cliente.puntos >= premio.puntos;
                                return (
                                    <li key={premio.id_premio} className={cx('flex items-center gap-3 rounded-xl p-3 ring-1', alcanza ? 'bg-white ring-slate-200' : 'bg-slate-50 ring-slate-100')}>
                                        <Gift className={cx('h-5 w-5 shrink-0', alcanza ? 'text-brand' : 'text-slate-300')} aria-hidden="true" />
                                        <div className="min-w-0 flex-1">
                                            <p className={cx('truncate text-sm font-medium', alcanza ? 'text-slate-900' : 'text-slate-400')}>{premio.nombre}</p>
                                            <p className="text-xs text-slate-500">{numero.format(premio.puntos)} pts{!alcanza && ` · faltan ${numero.format(premio.puntos - cliente.puntos)}`}</p>
                                        </div>
                                        <Button size="sm" disabled={!alcanza} loading={canjeando === premio.id_premio} onClick={() => canjear(premio)}>Canjear</Button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    {cliente.movimientos.length > 0 && (
                        <div>
                            <p className="mb-1.5 text-xs font-medium text-slate-700">Últimos movimientos</p>
                            <ul className="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                                {cliente.movimientos.map((m) => (
                                    <li key={m.id} className="flex items-center justify-between gap-3 px-3 py-2 text-xs">
                                        <span className="min-w-0 truncate text-slate-600">{m.descripcion}<span className="ml-2 text-slate-400">{m.fecha ? fecha.format(new Date(m.fecha)) : ''}</span></span>
                                        <span className={cx('font-mono font-semibold tabular-nums', m.puntos >= 0 ? 'text-emerald-700' : 'text-rose-700')}>{m.puntos >= 0 ? '+' : ''}{numero.format(m.puntos)}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            )}
        </Card>
    );
}

function FormularioPremio({ premio, abierto, onCerrar }) {
    const editando = Boolean(premio);
    const form = useForm(premioVacio);
    const { data, setData, errors, processing } = form;

    useEffect(() => {
        if (!abierto) return;
        form.clearErrors();
        setData(premio ? { nombre: premio.nombre, descripcion: premio.descripcion ?? '', puntos: String(premio.puntos), stock: premio.stock ?? '', orden: premio.orden ?? '', estado: premio.estado } : premioVacio);
    }, [abierto, premio]); // eslint-disable-line react-hooks/exhaustive-deps

    const guardar = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, stock: d.stock === '' ? null : Number(d.stock), orden: d.orden === '' ? null : Number(d.orden), puntos: Number(d.puntos) }));
        const opciones = { preserveScroll: true, onSuccess: () => { toast.success(editando ? 'Premio actualizado' : 'Premio publicado', data.nombre); onCerrar(); } };
        if (editando) form.put(`/fidelidad/premios/${premio.id_premio}`, opciones);
        else form.post('/fidelidad/premios', opciones);
    };

    return (
        <Dialog open={abierto} onClose={processing ? () => {} : onCerrar} title={editando ? 'Editar premio' : 'Publicar premio'} description="Lo verán los clientes en la página pública de puntos."
            footer={<><Button variant="secondary" onClick={onCerrar} disabled={processing}>Cancelar</Button><Button type="submit" form="formulario-premio" loading={processing}>{editando ? 'Guardar' : 'Publicar'}</Button></>}>
            <form id="formulario-premio" onSubmit={guardar} className="space-y-4 p-5" noValidate>
                <Field label="Premio" required error={errors.nombre}>
                    <Input autoFocus placeholder="Ej.: Arroz chaufa personal" value={data.nombre} onChange={(e) => setData('nombre', e.target.value)} />
                </Field>
                <Field label="Descripción" error={errors.descripcion} hint="Opcional. Condiciones o detalles del premio.">
                    <Textarea rows={2} maxLength={255} value={data.descripcion} onChange={(e) => setData('descripcion', e.target.value)} />
                </Field>
                <div className="grid gap-3 sm:grid-cols-3">
                    <Field label="Puntos" required error={errors.puntos}>
                        <Input inputMode="numeric" className="font-mono" placeholder="150" value={data.puntos} onChange={(e) => setData('puntos', e.target.value.replace(/\D/g, '').slice(0, 7))} />
                    </Field>
                    <Field label="Unidades" error={errors.stock} hint="Vacío = sin límite.">
                        <Input inputMode="numeric" className="font-mono" value={data.stock} onChange={(e) => setData('stock', e.target.value.replace(/\D/g, '').slice(0, 6))} />
                    </Field>
                    <Field label="Orden" error={errors.orden} hint="Menor aparece primero.">
                        <Input inputMode="numeric" className="font-mono" value={data.orden} onChange={(e) => setData('orden', e.target.value.replace(/\D/g, '').slice(0, 3))} />
                    </Field>
                </div>
                {editando && (
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" checked={data.estado} onChange={(e) => setData('estado', e.target.checked)} />
                        Publicado (visible para los clientes)
                    </label>
                )}
            </form>
        </Dialog>
    );
}

function Premios({ premios, puedeGestionar }) {
    const [formulario, setFormulario] = useState({ abierto: false, premio: null });

    const retirar = async (premio) => {
        const ok = await confirmar({ titulo: `¿Retirar «${premio.nombre}»?`, mensaje: 'Dejará de mostrarse al público y no se podrá canjear. Puedes volver a publicarlo editándolo.', confirmar: 'Retirar', tono: 'danger' });
        if (ok) router.delete(`/fidelidad/premios/${premio.id_premio}`, { preserveScroll: true, onSuccess: () => toast.success('Premio retirado', premio.nombre) });
    };

    return (
        <Card className="space-y-4 p-4 sm:p-5">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="font-semibold text-slate-900">Premios publicados</h2>
                    <p className="text-xs text-slate-500">Lo que los clientes pueden canjear con sus puntos.</p>
                </div>
                {puedeGestionar && <Button size="sm" icon={Plus} onClick={() => setFormulario({ abierto: true, premio: null })}>Publicar premio</Button>}
            </div>
            {premios.length === 0 ? (
                <EmptyState icon={Gift} title="Todavía no hay premios" description={puedeGestionar ? 'Publica el primero: por ejemplo, una gaseosa por 50 puntos.' : 'Un administrador debe publicarlos.'} />
            ) : (
                <ul className="divide-y divide-slate-100">
                    {premios.map((p) => (
                        <li key={p.id_premio} className="flex items-center gap-3 py-2.5">
                            <span className={cx('grid h-9 w-9 shrink-0 place-items-center rounded-lg', p.estado ? 'bg-brand-soft text-brand' : 'bg-slate-100 text-slate-400')}><Gift className="h-4 w-4" aria-hidden="true" /></span>
                            <div className="min-w-0 flex-1">
                                <p className={cx('truncate text-sm font-medium', p.estado ? 'text-slate-900' : 'text-slate-400 line-through')}>{p.nombre}</p>
                                <p className="truncate text-xs text-slate-500">{p.descripcion || '—'}</p>
                            </div>
                            <div className="hidden text-right sm:block">
                                <p className="font-mono text-sm font-semibold tabular-nums">{numero.format(p.puntos)} pts</p>
                                <p className="text-xs text-slate-500">{p.stock === null ? 'Sin límite' : `${p.stock} unid.`}</p>
                            </div>
                            {!p.estado ? <Badge>Retirado</Badge> : !p.disponible && <Badge tone="warning">Agotado</Badge>}
                            {puedeGestionar && (
                                <div className="flex gap-1">
                                    <IconButton icon={Pencil} label={`Editar ${p.nombre}`} onClick={() => setFormulario({ abierto: true, premio: p })} />
                                    {p.estado && <IconButton icon={Trash2} tone="danger" label={`Retirar ${p.nombre}`} onClick={() => retirar(p)} />}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <FormularioPremio abierto={formulario.abierto} premio={formulario.premio} onCerrar={() => setFormulario({ abierto: false, premio: null })} />
        </Card>
    );
}

/** Programa de puntos: 1 sol = 1 punto para clientes con DNI/RUC; canje en caja. */
export default function Index({ premios = [], canjes = [], resumen = {}, solesPorPunto = 1, puedeGestionarPremios = false }) {
    return (
        <AuthenticatedLayout header="Puntos y premios">
            <Head title="Puntos y premios" />
            <div className="space-y-4">
                <PageHeader title="Puntos y premios" icon={Award}
                    description={`Cada S/ ${solesPorPunto} pagado por un cliente con DNI o RUC suma 1 punto. Se canjean en caja.`}
                    actions={<a href="/puntos" target="_blank" rel="noopener" className={buttonClasses({ variant: 'secondary' })}><ExternalLink className="h-4 w-4" aria-hidden="true" />Ver página pública</a>} />

                <div className="grid gap-3 sm:grid-cols-3">
                    <Stat label="Clientes con puntos" value={numero.format(resumen.clientes_con_puntos ?? 0)} icon={Users} />
                    <Stat label="Puntos vigentes" value={numero.format(resumen.puntos_vigentes ?? 0)} icon={Sparkles} />
                    <Stat label="Canjes este mes" value={numero.format(resumen.canjes_mes ?? 0)} icon={Gift} />
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Canje premios={premios} />
                    <Premios premios={premios} puedeGestionar={puedeGestionarPremios} />
                </div>

                <Card className="p-4 sm:p-5">
                    <h2 className="mb-3 flex items-center gap-2 font-semibold text-slate-900"><History className="h-4 w-4 text-slate-400" aria-hidden="true" />Últimos canjes</h2>
                    {canjes.length === 0 ? <p className="text-sm text-slate-500">Aún no se canjearon premios.</p> : (
                        <ul className="divide-y divide-slate-100 text-sm">
                            {canjes.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span className="min-w-0"><b className="font-medium text-slate-900">{c.cliente}</b> <span className="font-mono text-xs text-slate-500">{c.documento}</span><br /><span className="text-xs text-slate-500">{c.descripcion} · entregó {c.entregado_por || '—'}</span></span>
                                    <span className="text-right text-xs text-slate-500"><span className="font-mono font-semibold text-rose-700">−{numero.format(c.puntos)}</span><br />{c.fecha ? fecha.format(new Date(c.fecha)) : ''}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
