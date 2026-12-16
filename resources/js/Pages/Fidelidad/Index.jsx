import { useEffect, useRef, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowDownRight, ArrowUpRight, Award, ExternalLink, Gift, History, ImagePlus, Loader2, MessageCircle, Pencil, Plus, Search, SlidersHorizontal, Sparkles, Star, Trash2, Users, X } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge, Button, Card, Dialog, EmptyState, Field, IconButton, Input, PageHeader, PaginacionServidor, SearchInput, Select, Stat, Table, TableEmpty, TBody, Td, Th, THead, Tr, Textarea, buttonClasses, confirmar, cx, toast } from '@/Components/ui';
import MensajeWhatsApp from '@/Components/WhatsApp/MensajeWhatsApp';

const numero = new Intl.NumberFormat('es-PE');
const fecha = new Intl.DateTimeFormat('es-PE', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
const fechaCorta = new Intl.DateTimeFormat('es-PE', { day: '2-digit', month: 'short', year: 'numeric' });

/** Navega la pantalla conservando solo los filtros con valor. */
function ir(parametros, opciones = {}) {
    const limpios = Object.fromEntries(Object.entries(parametros).filter(([, v]) => v !== '' && v !== null && v !== undefined));
    router.get('/fidelidad', limpios, { preserveScroll: true, preserveState: true, replace: true, ...opciones });
}

const TIPOS = {
    ACUMULA: { texto: 'Compra', tono: 'success', icono: ArrowUpRight },
    CANJE: { texto: 'Canje', tono: 'brand', icono: Gift },
    AJUSTE: { texto: 'Ajuste', tono: 'warning', icono: SlidersHorizontal },
};

const premioVacio = { nombre: '', descripcion: '', puntos: '', stock: '', orden: '', estado: true, imagen: null, quitar_imagen: false };
/** Límite de la foto al subirla; el servidor la reduce a 800 px en WebP (unas decenas de KB). */
const MB_MAXIMO_FOTO = 3;

/** Invitación al club por WhatsApp: con saldo si hay cliente, genérica si no. */
function InvitarClub({ cliente, abierto, onCerrar }) {
    const [datos, setDatos] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        if (!abierto) return undefined;
        let vigente = true;
        setDatos(null); setError(null);
        axios.post('/fidelidad/invitacion', { id_cliente: cliente?.id_cliente ?? null })
            .then(({ data }) => vigente && setDatos(data))
            .catch((err) => vigente && setError(err.response?.data?.message || 'No se pudo preparar el mensaje.'));
        return () => { vigente = false; };
    }, [abierto, cliente?.id_cliente]);

    const guardarCelular = (celular) => (cliente ? axios.post('/fidelidad/invitacion', { id_cliente: cliente.id_cliente, celular }) : Promise.resolve());

    return (
        <Dialog open={abierto} onClose={onCerrar} title="Invitar por WhatsApp" description={cliente ? `${cliente.nombre} · ${numero.format(cliente.puntos)} puntos` : 'Comparte la página del club de puntos.'}
            footer={<Button variant="secondary" onClick={onCerrar}>Cerrar</Button>}>
            <div className="p-5">
                {!datos && !error && <p className="flex items-center gap-2 text-sm text-slate-500"><Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />Preparando el mensaje…</p>}
                {error && <p className="text-sm text-rose-700" role="alert">{error}</p>}
                {datos && <MensajeWhatsApp mensajeInicial={datos.mensaje} celularInicial={datos.celular_sugerido ?? ''} onAntesDeEnviar={guardarCelular}
                    hintCelular={cliente ? (datos.celular_sugerido ? 'Tomado de la ficha del cliente. Si escribes otro, se actualiza la ficha.' : 'Se guardará en la ficha del cliente.') : undefined} />}
                <p className="mt-3 text-xs text-slate-500">El texto por defecto se cambia en Datos generales › Mensajes de WhatsApp.</p>
            </div>
        </Dialog>
    );
}

/** Busca al cliente por DNI/RUC, muestra su saldo y entrega premios. */
function Canje({ premios, onInvitar, documentoInicial = '' }) {
    const [documento, setDocumento] = useState(documentoInicial);
    const [buscando, setBuscando] = useState(false);
    const [error, setError] = useState(null);
    const [cliente, setCliente] = useState(null);
    const [canjeando, setCanjeando] = useState(null);
    const disponibles = premios.filter((p) => p.disponible);

    const buscar = async (e) => {
        e?.preventDefault();
        if (!/^[A-Z0-9]{8,15}$/.test(documento)) {
            setError('Escribe un DNI, RUC, carné de extranjería o pasaporte.');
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

    // Al llegar desde la lista de clientes, el documento ya viene escrito.
    useEffect(() => { if (documentoInicial) buscar(); }, []); // eslint-disable-line react-hooks/exhaustive-deps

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
                <Input aria-label="Documento del cliente (DNI, RUC, carné de extranjería o pasaporte)" autoCapitalize="characters" autoComplete="off" className="h-10 font-mono text-base tracking-widest" placeholder="DNI, RUC o carné" autoFocus
                    value={documento} onChange={(e) => { setDocumento(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15)); setError(null); }} />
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
                    <Button variant="secondary" size="sm" icon={MessageCircle} onClick={() => onInvitar(cliente)}>Enviarle su saldo por WhatsApp</Button>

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
        setData(premio ? { ...premioVacio, nombre: premio.nombre, descripcion: premio.descripcion ?? '', puntos: String(premio.puntos), stock: premio.stock ?? '', orden: premio.orden ?? '', estado: premio.estado } : premioVacio);
    }, [abierto, premio]); // eslint-disable-line react-hooks/exhaustive-deps

    const [vistaFoto, setVistaFoto] = useState(null);
    useEffect(() => {
        if (!data.imagen) { setVistaFoto(null); return undefined; }
        const url = URL.createObjectURL(data.imagen);
        setVistaFoto(url);
        return () => URL.revokeObjectURL(url);
    }, [data.imagen]);
    const fotoActual = vistaFoto || (!data.quitar_imagen ? premio?.imagen_url : null);

    const elegirFoto = (archivo) => {
        if (!archivo) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type)) {
            form.setError('imagen', 'Usa una foto JPG, PNG o WebP.');
            return;
        }
        if (archivo.size > MB_MAXIMO_FOTO * 1024 * 1024) {
            form.setError('imagen', `La foto pesa ${(archivo.size / 1024 / 1024).toFixed(1)} MB; el máximo es ${MB_MAXIMO_FOTO} MB.`);
            return;
        }
        form.clearErrors('imagen');
        setData((d) => ({ ...d, imagen: archivo, quitar_imagen: false }));
    };

    const guardar = (e) => {
        e.preventDefault();
        // Con archivo se envía como formulario; al editar se indica el método PUT.
        form.transform((d) => ({
            ...d,
            ...(editando ? { _method: 'put' } : {}),
            stock: d.stock === '' ? '' : Number(d.stock),
            orden: d.orden === '' ? '' : Number(d.orden),
            puntos: Number(d.puntos),
            estado: d.estado ? 1 : 0,
            quitar_imagen: d.quitar_imagen ? 1 : 0,
            imagen: d.imagen ?? undefined,
        }));
        const opciones = { preserveScroll: true, forceFormData: true, onSuccess: () => { toast.success(editando ? 'Premio actualizado' : 'Premio publicado', data.nombre); onCerrar(); } };
        form.post(editando ? `/fidelidad/premios/${premio.id_premio}` : '/fidelidad/premios', opciones);
    };

    return (
        <Dialog open={abierto} onClose={processing ? () => {} : onCerrar} title={editando ? 'Editar premio' : 'Publicar premio'} description="Lo verán los clientes en la página pública de puntos."
            footer={<><Button variant="secondary" onClick={onCerrar} disabled={processing}>Cancelar</Button><Button type="submit" form="formulario-premio" loading={processing}>{editando ? 'Guardar' : 'Publicar'}</Button></>}>
            <form id="formulario-premio" onSubmit={guardar} className="space-y-4 p-5" noValidate>
                <Field label="Premio" required error={errors.nombre}>
                    <Input autoFocus placeholder="Ej.: Arroz chaufa personal" value={data.nombre} onChange={(e) => setData('nombre', e.target.value)} />
                </Field>
                <Field label="Foto" error={errors.imagen} hint={`Opcional. JPG, PNG o WebP hasta ${MB_MAXIMO_FOTO} MB; se reduce automáticamente para que la página cargue rápido.`}>
                    <div className="flex items-center gap-3">
                        <label className={cx('relative grid h-20 w-20 shrink-0 cursor-pointer place-items-center overflow-hidden rounded-xl ring-1 focus-within:ring-2 focus-within:ring-brand', fotoActual ? 'ring-slate-200' : 'border-2 border-dashed border-slate-300 ring-transparent hover:border-slate-400')}>
                            {fotoActual ? <img src={fotoActual} alt="" className="h-full w-full object-cover" /> : <ImagePlus className="h-6 w-6 text-slate-400" aria-hidden="true" />}
                            <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" aria-label="Elegir foto del premio"
                                onChange={(e) => { elegirFoto(e.target.files?.[0]); e.target.value = ''; }} />
                        </label>
                        <div className="text-xs text-slate-500">
                            {data.imagen ? <p>{data.imagen.name} · {(data.imagen.size / 1024).toFixed(0)} KB</p> : <p>{fotoActual ? 'Toca la foto para cambiarla.' : 'Toca el recuadro para elegir una foto.'}</p>}
                            {fotoActual && (
                                <button type="button" className="mt-1 inline-flex items-center gap-1 font-medium text-rose-600 hover:text-rose-700"
                                    onClick={() => setData((d) => ({ ...d, imagen: null, quitar_imagen: Boolean(premio?.imagen_url) }))}>
                                    <X className="h-3 w-3" aria-hidden="true" />Quitar foto
                                </button>
                            )}
                        </div>
                    </div>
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
                            {p.imagen_url
                                ? <img src={p.imagen_url} alt="" loading="lazy" className={cx('h-10 w-10 shrink-0 rounded-lg object-cover', !p.estado && 'opacity-40 grayscale')} />
                                : <span className={cx('grid h-10 w-10 shrink-0 place-items-center rounded-lg', p.estado ? 'bg-brand-soft text-brand' : 'bg-slate-100 text-slate-400')}><Gift className="h-4 w-4" aria-hidden="true" /></span>}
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

/** Ajuste manual de puntos con motivo obligatorio (solo administradores). */
function AjustePuntos({ cliente, onCerrar }) {
    const form = useForm({ id_cliente: '', operacion: 'sumar', cantidad: '', motivo: '' });
    const { data, setData, errors, processing } = form;

    useEffect(() => {
        if (!cliente) return;
        form.clearErrors();
        setData({ id_cliente: cliente.id_cliente, operacion: 'sumar', cantidad: '', motivo: '' });
    }, [cliente]); // eslint-disable-line react-hooks/exhaustive-deps

    const cantidad = Number(data.cantidad || 0);
    const nuevo = cliente ? cliente.puntos + (data.operacion === 'sumar' ? cantidad : -cantidad) : 0;

    const guardar = (e) => {
        e.preventDefault();
        form.transform((d) => ({ id_cliente: d.id_cliente, puntos: d.operacion === 'sumar' ? Number(d.cantidad) : -Number(d.cantidad), motivo: d.motivo }));
        form.post('/fidelidad/ajustes', { preserveScroll: true, onSuccess: () => { toast.success('Puntos ajustados', `${cliente.nombre}: ${numero.format(nuevo)} puntos`); onCerrar(); } });
    };

    return (
        <Dialog open={Boolean(cliente)} onClose={processing ? () => {} : onCerrar} title="Ajustar puntos" description={cliente ? `${cliente.nombre} · saldo actual ${numero.format(cliente.puntos)} puntos` : ''}
            footer={<><Button variant="secondary" onClick={onCerrar} disabled={processing}>Cancelar</Button><Button type="submit" form="formulario-ajuste" loading={processing} disabled={!cantidad || nuevo < 0}>Guardar ajuste</Button></>}>
            <form id="formulario-ajuste" onSubmit={guardar} className="space-y-4 p-5" noValidate>
                <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Tipo de ajuste">
                    {[['sumar', 'Sumar puntos'], ['restar', 'Restar puntos']].map(([valor, texto]) => (
                        <button key={valor} type="button" role="radio" aria-checked={data.operacion === valor} onClick={() => setData('operacion', valor)}
                            className={cx('h-10 rounded-lg text-sm font-medium ring-1 transition-colors', data.operacion === valor ? 'bg-brand text-white ring-brand' : 'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50')}>{texto}</button>
                    ))}
                </div>
                <Field label="Cantidad de puntos" required error={errors.puntos}>
                    <Input autoFocus inputMode="numeric" className="font-mono" placeholder="50" value={data.cantidad} onChange={(e) => setData('cantidad', e.target.value.replace(/\D/g, '').slice(0, 6))} />
                </Field>
                <Field label="Motivo" required error={errors.motivo} hint="Queda en el historial de movimientos.">
                    <Input maxLength={150} placeholder="Ej.: compra registrada sin DNI el 12/12" value={data.motivo} onChange={(e) => setData('motivo', e.target.value)} />
                </Field>
                {cantidad > 0 && (
                    <p className={cx('rounded-lg px-3 py-2 text-sm', nuevo < 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-50 text-slate-700')}>
                        {nuevo < 0 ? `Solo tiene ${numero.format(cliente.puntos)} puntos.` : <>Nuevo saldo: <strong className="tabular-nums">{numero.format(nuevo)} puntos</strong></>}
                    </p>
                )}
            </form>
        </Dialog>
    );
}

/** Búsqueda con pausa corta: recarga el listado desde el servidor. */
function useFiltro(inicial, aplicar) {
    const [valor, setValor] = useState(inicial ?? '');
    const primera = useRef(true);
    useEffect(() => {
        if (primera.current) { primera.current = false; return undefined; }
        const t = setTimeout(() => aplicar(valor.trim()), 350);
        return () => clearTimeout(t);
    }, [valor]); // eslint-disable-line react-hooks/exhaustive-deps
    return [valor, setValor];
}

function ClientesConPuntos({ clientes, filtros, puedeAjustar, onCanjear, onInvitar, onAjustar }) {
    const [buscar, setBuscar] = useFiltro(filtros.buscar, (termino) => ir({ tab: 'clientes', buscar: termino, orden: filtros.orden }, { only: ['clientes', 'filtros'] }));
    const filas = clientes?.data ?? [];

    return (
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3 sm:p-4">
                <SearchInput value={buscar} onChange={setBuscar} placeholder="Nombre o documento…" label="Buscar cliente" className="w-full sm:w-72" />
                <div className="w-full sm:w-56"><Select aria-label="Ordenar clientes" className="h-10" value={filtros.orden} onChange={(e) => ir({ tab: 'clientes', buscar, orden: e.target.value }, { only: ['clientes', 'filtros'] })}>
                    <option value="puntos">Más puntos primero</option>
                    <option value="reciente">Actividad más reciente</option>
                    <option value="nombre">Nombre (A–Z)</option>
                </Select></div>
            </div>
            <Table caption="Clientes con puntos">
                <THead>
                    <Th className="hidden w-12 sm:table-cell" align="center">#</Th>
                    <Th>Cliente</Th>
                    <Th align="right" className="hidden sm:table-cell">Saldo</Th>
                    <Th align="right" className="hidden md:table-cell">Ganados</Th>
                    <Th align="right" className="hidden md:table-cell">Canjes</Th>
                    <Th className="hidden lg:table-cell">Último movimiento</Th>
                    <Th align="right"><span className="sr-only">Acciones</span></Th>
                </THead>
                <TBody>
                    {filas.length === 0 ? (
                        <TableEmpty colSpan={7} title={filtros.buscar ? 'Ningún cliente coincide' : 'Todavía nadie tiene puntos'}
                            description={filtros.buscar ? 'Prueba con otro nombre o documento.' : 'Los puntos se suman al cobrar con DNI, RUC o carné.'} />
                    ) : filas.map((c) => (
                        <Tr key={c.id_cliente}>
                            <Td align="center" className="hidden sm:table-cell">
                                {c.puesto ? <span className={cx('inline-grid h-7 min-w-7 place-items-center rounded-full px-1 text-xs font-semibold tabular-nums', c.puesto <= 3 ? 'bg-amber-100 text-amber-800' : 'text-slate-500')}>{c.puesto}</span> : <span className="text-slate-300">—</span>}
                            </Td>
                            <Td>
                                <p className="max-w-[10rem] truncate font-medium text-slate-900 sm:max-w-[16rem]">{c.nombre}</p>
                                <p className="font-mono text-xs text-slate-500">{c.documento}{c.telefono && <span className="ml-2 hidden font-sans sm:inline">· {c.telefono}</span>}</p>
                                <p className="mt-0.5 text-xs font-semibold text-amber-700 tabular-nums sm:hidden">{c.puesto ? `#${c.puesto} · ` : ''}{numero.format(c.puntos)} puntos</p>
                            </Td>
                            <Td align="right" className="hidden sm:table-cell"><span className="font-mono text-base font-semibold text-amber-700 tabular-nums">{numero.format(c.puntos)}</span></Td>
                            <Td align="right" className="hidden font-mono tabular-nums text-slate-600 md:table-cell">{numero.format(c.ganados)}</Td>
                            <Td align="right" className="hidden tabular-nums text-slate-600 md:table-cell">{c.canjes}</Td>
                            <Td className="hidden text-xs text-slate-500 lg:table-cell">{c.ultimo_movimiento ? fechaCorta.format(new Date(c.ultimo_movimiento)) : '—'}</Td>
                            <Td align="right">
                                <div className="flex justify-end gap-1">
                                    <Button size="sm" variant="secondary" icon={Gift} aria-label={`Canjear premio para ${c.nombre}`} onClick={() => onCanjear(c)}><span className="hidden sm:inline">Canjear</span></Button>
                                    <IconButton icon={MessageCircle} label={`Enviar saldo por WhatsApp a ${c.nombre}`} onClick={() => onInvitar(c)} />
                                    <span className="hidden sm:contents"><IconButton icon={History} label={`Ver movimientos de ${c.nombre}`} onClick={() => ir({ tab: 'movimientos', buscar: c.documento }, { preserveState: false })} /></span>
                                    {puedeAjustar && <IconButton icon={SlidersHorizontal} label={`Ajustar puntos de ${c.nombre}`} onClick={() => onAjustar(c)} />}
                                </div>
                            </Td>
                        </Tr>
                    ))}
                </TBody>
            </Table>
            <PaginacionServidor paginador={clientes} entidad="clientes" />
        </Card>
    );
}

function Movimientos({ movimientos, filtros }) {
    const [buscar, setBuscar] = useFiltro(filtros.buscar, (termino) => ir({ tab: 'movimientos', buscar: termino, tipo: filtros.tipo }, { only: ['movimientos', 'filtros'] }));
    const filas = movimientos?.data ?? [];

    return (
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3 sm:p-4">
                <SearchInput value={buscar} onChange={setBuscar} placeholder="Cliente o documento…" label="Buscar movimientos de un cliente" className="w-full sm:w-72" />
                <div className="w-full sm:w-56"><Select aria-label="Tipo de movimiento" className="h-10" value={filtros.tipo} onChange={(e) => ir({ tab: 'movimientos', buscar, tipo: e.target.value }, { only: ['movimientos', 'filtros'] })}>
                    <option value="">Todos los tipos</option>
                    <option value="ACUMULA">Compras (suman)</option>
                    <option value="CANJE">Canjes (restan)</option>
                    <option value="AJUSTE">Ajustes manuales</option>
                </Select></div>
            </div>
            <Table caption="Movimientos de puntos">
                <THead>
                    <Th className="hidden sm:table-cell">Fecha</Th>
                    <Th>Cliente</Th>
                    <Th className="hidden sm:table-cell">Detalle</Th>
                    <Th align="right">Puntos</Th>
                    <Th align="right" className="hidden md:table-cell">Saldo</Th>
                    <Th className="hidden lg:table-cell">Registró</Th>
                </THead>
                <TBody>
                    {filas.length === 0 ? (
                        <TableEmpty colSpan={6} title="Sin movimientos" description={filtros.buscar || filtros.tipo ? 'Cambia la búsqueda o el tipo.' : 'Aparecerán al cobrar con DNI y al canjear premios.'} />
                    ) : filas.map((m) => {
                        const tipo = TIPOS[m.tipo] ?? TIPOS.AJUSTE;
                        return (
                            <Tr key={m.id}>
                                <Td className="hidden whitespace-nowrap text-xs text-slate-500 sm:table-cell">{m.fecha ? fecha.format(new Date(m.fecha)) : '—'}</Td>
                                <Td>
                                    <p className="max-w-[13rem] truncate font-medium text-slate-900 sm:max-w-[14rem]">{m.cliente ?? '—'}</p>
                                    <p className="font-mono text-xs text-slate-500">{m.documento}</p>
                                    <p className="mt-1 flex items-center gap-2 text-xs text-slate-500 sm:hidden"><Badge tone={tipo.tono}>{tipo.texto}</Badge>{m.fecha ? fecha.format(new Date(m.fecha)) : ''}</p>
                                </Td>
                                <Td className="hidden sm:table-cell">
                                    <Badge tone={tipo.tono} icon={tipo.icono}>{tipo.texto}</Badge>
                                    <p className="mt-1 max-w-[18rem] truncate text-xs text-slate-500">{m.descripcion}</p>
                                </Td>
                                <Td align="right"><span className={cx('font-mono font-semibold tabular-nums', m.puntos >= 0 ? 'text-emerald-700' : 'text-rose-700')}>{m.puntos >= 0 ? '+' : '−'}{numero.format(Math.abs(m.puntos))}</span></Td>
                                <Td align="right" className="hidden font-mono tabular-nums text-slate-600 md:table-cell">{numero.format(m.saldo)}</Td>
                                <Td className="hidden text-xs text-slate-500 lg:table-cell">{m.usuario || 'Automático'}</Td>
                            </Tr>
                        );
                    })}
                </TBody>
            </Table>
            <PaginacionServidor paginador={movimientos} entidad="movimientos" />
        </Card>
    );
}

function UltimosCanjes({ canjes }) {
    return (
        <Card className="p-4 sm:p-5">
            <h2 className="mb-3 flex items-center gap-2 font-semibold text-slate-900"><History className="h-4 w-4 text-slate-400" aria-hidden="true" />Últimos canjes</h2>
            {canjes.length === 0 ? <p className="text-sm text-slate-500">Aún no se canjearon premios.</p> : (
                <ul className="divide-y divide-slate-100 text-sm">
                    {canjes.map((c) => (
                        <li key={c.id} className="flex items-start justify-between gap-3 py-2">
                            <span className="min-w-0">
                                <span className="block truncate font-medium text-slate-900">{c.cliente}</span>
                                <span className="block truncate text-xs text-slate-500">{c.descripcion.replace(/^Canje: /, '')} · {c.entregado_por || '—'}</span>
                            </span>
                            <span className="shrink-0 text-right text-xs text-slate-500"><span className="font-mono font-semibold text-rose-700">−{numero.format(c.puntos)}</span><br />{c.fecha ? fecha.format(new Date(c.fecha)) : ''}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

/** Programa de puntos: 1 sol = 1 punto para clientes identificados; canje en caja. */
export default function Index({ pestana = 'canje', filtros = {}, premios = [], clientes = null, movimientos = null, canjes = [], resumen = {}, solesPorPunto = 1, puedeGestionarPremios = false }) {
    const [invitar, setInvitar] = useState({ abierto: false, cliente: null });
    const [ajustar, setAjustar] = useState(null);
    const publicados = premios.filter((p) => p.estado).length;

    const pestanas = [
        ['canje', 'Canjear en caja', Gift, null],
        ['clientes', 'Clientes con puntos', Users, resumen.clientes_con_puntos],
        ['movimientos', 'Movimientos', History, null],
        ['premios', 'Premios', Award, publicados],
    ];

    return (
        <AuthenticatedLayout header="Puntos y premios">
            <Head title="Puntos y premios" />
            <div className="space-y-4">
                <PageHeader title="Puntos y premios" icon={Award}
                    description={`Cada S/ ${solesPorPunto} pagado por un cliente identificado (DNI, RUC o carné) suma 1 punto. Se canjean en caja.`}
                    actions={<>
                        <Button variant="secondary" icon={MessageCircle} onClick={() => setInvitar({ abierto: true, cliente: null })}>Invitar por WhatsApp</Button>
                        <a href="/puntos" target="_blank" rel="noopener" className={buttonClasses({ variant: 'secondary' })}><ExternalLink className="h-4 w-4" aria-hidden="true" />Ver página pública</a>
                    </>} />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Stat label="Clientes con puntos" value={numero.format(resumen.clientes_con_puntos ?? 0)} icon={Users} />
                    <Stat label="Puntos por canjear" value={numero.format(resumen.puntos_vigentes ?? 0)} icon={Sparkles} hint="Saldo total de los clientes." />
                    <Stat label="Ganados este mes" value={`+${numero.format(resumen.ganados_mes ?? 0)}`} icon={ArrowUpRight} tone="success" />
                    <Stat label="Canjeados este mes" value={`−${numero.format(resumen.canjeados_mes ?? 0)}`} icon={ArrowDownRight} hint={`${numero.format(resumen.canjes_mes ?? 0)} premios entregados.`} />
                </div>

                <nav className="flex gap-1 overflow-x-auto border-b border-slate-200" aria-label="Secciones de puntos">
                    {pestanas.map(([clave, texto, Icono, cuenta]) => (
                        <button key={clave} type="button" aria-current={pestana === clave ? 'page' : undefined}
                            onClick={() => ir({ tab: clave }, { preserveState: false })}
                            className={cx('-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-brand',
                                pestana === clave ? 'border-brand text-brand-ink' : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800')}>
                            <Icono className="h-4 w-4" aria-hidden="true" />{texto}
                            {cuenta !== null && cuenta !== undefined && <span className={cx('rounded-full px-1.5 text-xs tabular-nums', pestana === clave ? 'bg-brand-soft text-brand-ink' : 'bg-slate-100 text-slate-500')}>{numero.format(cuenta)}</span>}
                        </button>
                    ))}
                </nav>

                {pestana === 'canje' && (
                    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                        <Canje key={filtros.documento} premios={premios} documentoInicial={filtros.documento} onInvitar={(cliente) => setInvitar({ abierto: true, cliente })} />
                        <UltimosCanjes canjes={canjes} />
                    </div>
                )}
                {pestana === 'clientes' && (
                    <ClientesConPuntos clientes={clientes} filtros={filtros} puedeAjustar={puedeGestionarPremios}
                        onCanjear={(c) => ir({ tab: 'canje', documento: c.documento }, { preserveState: false })}
                        onInvitar={(c) => setInvitar({ abierto: true, cliente: c })}
                        onAjustar={setAjustar} />
                )}
                {pestana === 'movimientos' && <Movimientos movimientos={movimientos} filtros={filtros} />}
                {pestana === 'premios' && <Premios premios={premios} puedeGestionar={puedeGestionarPremios} />}
            </div>
            <InvitarClub abierto={invitar.abierto} cliente={invitar.cliente} onCerrar={() => setInvitar({ abierto: false, cliente: null })} />
            <AjustePuntos cliente={ajustar} onCerrar={() => setAjustar(null)} />
        </AuthenticatedLayout>
    );
}
