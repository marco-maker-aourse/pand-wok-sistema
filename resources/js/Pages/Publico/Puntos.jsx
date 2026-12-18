import { useEffect, useMemo, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { Check, ChevronLeft, ChevronRight, Clock, Loader2, MapPin, Phone, Plus } from 'lucide-react';

/*
 * Página pública del club de puntos, con estructura de web de cadena de restaurantes:
 * barra fija, carrusel de promos, consulta de saldo, promos canjeables en carrusel,
 * cómo funciona, locales y preguntas frecuentes.
 * Paleta: marca (Datos generales; por defecto laca #B3261E) · sillao #2B1A12 · crema #FFF8EE · mostaza #F6C744 (solo puntos).
 * Lo memorable: cada promo es un cupón troquelado (muescas y línea punteada) y el sello que cae con el saldo.
 */
const numero = new Intl.NumberFormat('es-PE');
const FUENTE = "'Bricolage Grotesque', ui-sans-serif, system-ui, sans-serif";
const LACA = '#B3261E';

/** Usa el color de la marca solo si es lo bastante oscuro para leer texto blanco encima. */
function colorMarca(hex) {
    const limpio = /^#?([0-9a-f]{6})$/i.exec(String(hex ?? '').trim())?.[1];
    if (!limpio) return LACA;
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(limpio.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05) >= 4.5 ? `#${limpio}` : LACA;
}

const ESTILOS = `
.pw-display { font-family: ${FUENTE}; font-variation-settings: 'wdth' 75, 'opsz' 96; font-weight: 800; letter-spacing: -0.025em; }
@keyframes pw-sello {
  0%   { opacity: 0; transform: rotate(-8deg) scale(1.7); }
  60%  { opacity: 1; transform: rotate(-8deg) scale(0.94); }
  100% { opacity: 1; transform: rotate(-8deg) scale(1); }
}
.pw-sello { transform: rotate(-8deg); animation: pw-sello 420ms cubic-bezier(.2,.9,.3,1.2) both; }
@keyframes pw-vapor { 0%,100% { transform: translateY(0); opacity: .5; } 50% { transform: translateY(-5px); opacity: .95; } }
.pw-vapor path { animation: pw-vapor 3.2s ease-in-out infinite; }
.pw-vapor path:nth-child(2) { animation-delay: .5s; }
.pw-vapor path:nth-child(3) { animation-delay: 1s; }
@media (prefers-reduced-motion: reduce) { .pw-sello, .pw-vapor path { animation: none; } .pw-carril { scroll-behavior: auto !important; } }
.pw-foco:focus-visible { outline: 3px solid #F6C744; outline-offset: 3px; }
.pw-carril { scroll-snap-type: x mandatory; scroll-behavior: smooth; scrollbar-width: none; overscroll-behavior-x: contain; }
.pw-carril::-webkit-scrollbar { display: none; }
.pw-carril > * { scroll-snap-align: start; }
/* Cupón troquelado: dos muescas a la altura de la línea punteada. */
.pw-cupon { -webkit-mask: radial-gradient(circle 11px at 0 var(--corte), #0000 98%, #000) left / 51% 100% no-repeat, radial-gradient(circle 11px at 100% var(--corte), #0000 98%, #000) right / 51% 100% no-repeat;
            mask: radial-gradient(circle 11px at 0 var(--corte), #0000 98%, #000) left / 51% 100% no-repeat, radial-gradient(circle 11px at 100% var(--corte), #0000 98%, #000) right / 51% 100% no-repeat; }
.pw-troquel { background-image: linear-gradient(90deg, rgb(43 26 18 / .45) 50%, transparent 0); background-size: 10px 2px; background-repeat: repeat-x; height: 2px; }
details > summary { list-style: none; } details > summary::-webkit-details-marker { display: none; }
details[open] .pw-mas { transform: rotate(45deg); }
`;

/** Wok con vapor; ilustra cuando una promo no tiene foto. */
function Wok({ className, trazo = '#FFF8EE' }) {
    return (
        <svg viewBox="0 0 200 150" className={className} fill="none" stroke={trazo} strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <g className="pw-vapor" strokeWidth="4" opacity=".8">
                <path d="M74 52c-8-10 8-16 0-28" />
                <path d="M100 48c-8-10 8-16 0-28" />
                <path d="M126 52c-8-10 8-16 0-28" />
            </g>
            <path d="M30 74h140c0 30-30 52-70 52s-70-22-70-52Z" fill="rgb(255 248 238 / .14)" />
            <path d="M170 76l26-10M30 76 6 70" />
            <path d="M64 92c10 8 24 12 36 12" strokeWidth="3.5" opacity=".6" />
        </svg>
    );
}

/** Color de la marca con un patrón tenue de nubes chinas. */
function FondoMarca({ color, children, className = '' }) {
    return (
        <div className={`relative grid place-items-center overflow-hidden ${className}`} style={{ backgroundColor: color }}>
            <svg className="absolute inset-0 h-full w-full opacity-[0.13]" aria-hidden="true">
                <defs>
                    <pattern id="pw-nubes" width="56" height="40" patternUnits="userSpaceOnUse">
                        <path d="M6 28a8 8 0 0 1 8-8 10 10 0 0 1 19-3 7 7 0 0 1 9 7h-6a4 4 0 0 0-7 0" fill="none" stroke="#FFF8EE" strokeWidth="2" strokeLinecap="round" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#pw-nubes)" />
            </svg>
            <div className="relative">{children}</div>
        </div>
    );
}

function IconoWhatsApp({ className }) {
    return (
        <svg viewBox="0 0 24 24" className={className} aria-hidden="true" fill="currentColor">
            <path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4.1-.2 0-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.2-.2-.4-.3Z" />
        </svg>
    );
}

function Foto({ premio, color, className = '' }) {
    return premio.imagen_url
        ? <img src={premio.imagen_url} alt={premio.nombre} loading="lazy" decoding="async" className={`h-full w-full object-cover ${className}`} />
        : <FondoMarca color={color} className={`h-full w-full ${className}`}><Wok className="w-24" /></FondoMarca>;
}

/** Carril con desplazamiento por tramos, flechas y puntos de posición. */
function useCarril(cantidad) {
    const carril = useRef(null);
    const [indice, setIndice] = useState(0);

    useEffect(() => {
        const el = carril.current;
        if (!el) return undefined;
        const alDesplazar = () => {
            const ancho = el.firstElementChild?.getBoundingClientRect().width || el.clientWidth;
            setIndice(Math.min(cantidad - 1, Math.round(el.scrollLeft / ancho)));
        };
        el.addEventListener('scroll', alDesplazar, { passive: true });
        return () => el.removeEventListener('scroll', alDesplazar);
    }, [cantidad]);

    const ir = (destino) => {
        const el = carril.current;
        const hijo = el?.children[Math.max(0, Math.min(cantidad - 1, destino))];
        if (el && hijo) el.scrollTo({ left: hijo.offsetLeft - el.offsetLeft });
    };

    return { carril, indice, ir };
}

function Flechas({ indice, total, ir, etiqueta, clara = false }) {
    const tono = clara ? 'bg-white text-[#2B1A12] disabled:opacity-40' : 'border-2 border-[#2B1A12]/15 bg-white text-[#2B1A12] disabled:opacity-30';
    return (
        <div className="flex gap-2">
            <button type="button" className={`pw-foco grid h-10 w-10 place-items-center rounded-full ${tono}`} onClick={() => ir(indice - 1)} disabled={indice === 0} aria-label={`${etiqueta} anterior`}><ChevronLeft className="h-5 w-5" aria-hidden="true" /></button>
            <button type="button" className={`pw-foco grid h-10 w-10 place-items-center rounded-full ${tono}`} onClick={() => ir(indice + 1)} disabled={indice >= total - 1} aria-label={`${etiqueta} siguiente`}><ChevronRight className="h-5 w-5" aria-hidden="true" /></button>
        </div>
    );
}

function Puntos3({ total, indice, ir, color }) {
    if (total < 2) return null;
    return (
        <div className="flex justify-center gap-1.5" aria-hidden="true">
            {Array.from({ length: total }, (_, i) => (
                <button key={i} type="button" tabIndex={-1} onClick={() => ir(i)} className="h-2 rounded-full transition-all" style={{ width: i === indice ? 22 : 8, backgroundColor: i === indice ? color : 'rgb(43 26 18 / .2)' }} />
            ))}
        </div>
    );
}

/** Portada: carrusel de las promos con foto (o, si no hay, la bienvenida al club). */
function Portada({ premios, color, nombre }) {
    const diapositivas = premios.filter((p) => p.imagen_url).slice(0, 5);
    const { carril, indice, ir } = useCarril(Math.max(1, diapositivas.length));

    const bienvenida = (
        <FondoMarca color={color} className="min-h-[19rem] w-full px-6 py-10 text-white md:min-h-[26rem]">
            <div className="mx-auto flex max-w-5xl flex-col items-center gap-6 text-center md:flex-row md:text-left">
                <div className="flex-1">
                    <h1 className="pw-display text-[3.1rem] leading-[0.9] sm:text-7xl">Cada sol que pagas te da un punto.</h1>
                    <p className="mt-4 text-lg text-white/85">Da tu DNI al pagar en {nombre} y cambia tus puntos por platos y bebidas.</p>
                </div>
                <Wok className="w-40 md:w-64" />
            </div>
        </FondoMarca>
    );

    return (
        <section aria-label="Promociones" className="relative">
            {diapositivas.length === 0 ? bienvenida : (
                <>
                    <h1 className="sr-only">Club de puntos de {nombre}: cada sol que pagas te da un punto.</h1>
                    <div ref={carril} className="pw-carril flex overflow-x-auto">
                        {diapositivas.map((p) => (
                            <a key={p.id_premio} href="#promos" className="pw-foco relative block w-full shrink-0">
                                <div className="aspect-[4/3] w-full overflow-hidden sm:aspect-[16/7]"><Foto premio={p} color={color} /></div>
                                <div className="absolute inset-0 flex items-end bg-gradient-to-t from-black/80 via-black/25 to-transparent">
                                    <div className="mx-auto flex w-full max-w-6xl items-end justify-between gap-4 px-5 pb-10 text-white">
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold text-[#F6C744]">Canjéala con tus puntos</p>
                                            <p className="pw-display mt-1 text-4xl leading-[0.95] sm:text-6xl">{p.nombre}</p>
                                        </div>
                                        <span className="pw-display shrink-0 rounded-2xl bg-[#F6C744] px-4 py-2 text-3xl text-[#2B1A12] sm:text-4xl">{numero.format(p.puntos)}<span className="ml-1 font-sans text-sm font-bold">pts</span></span>
                                    </div>
                                </div>
                            </a>
                        ))}
                    </div>
                    {diapositivas.length > 1 && (
                        <>
                            <div className="absolute inset-x-0 bottom-3"><Puntos3 total={diapositivas.length} indice={indice} ir={ir} color="#F6C744" /></div>
                            <div className="absolute right-4 top-4 hidden sm:block"><Flechas indice={indice} total={diapositivas.length} ir={ir} etiqueta="Promo" clara /></div>
                        </>
                    )}
                </>
            )}
        </section>
    );
}

/** Franja de consulta justo debajo de la portada, como el "elige tu dirección" de una cadena. */
function Consulta({ onSaldo, color }) {
    const [documento, setDocumento] = useState('');
    const [consultando, setConsultando] = useState(false);
    const [error, setError] = useState(null);
    const [saldo, setSaldo] = useState(null);
    const llave = useRef(0);

    const consultar = async (e) => {
        e.preventDefault();
        if (!/^[A-Z0-9]{8,15}$/.test(documento)) {
            setError('Escribe tu DNI, RUC, carné de extranjería o pasaporte.');
            return;
        }
        setConsultando(true); setError(null);
        try {
            const { data } = await axios.post('/puntos/consulta', { documento });
            llave.current += 1;
            setSaldo(data.data);
            onSaldo(data.data.puntos);
        } catch (err) {
            setError(err.response?.status === 429
                ? 'Hiciste varias consultas seguidas. Espera un minuto y vuelve a intentarlo.'
                : err.response?.data?.errors?.documento?.[0] || 'No se pudo consultar ahora. Vuelve a intentarlo en unos minutos.');
        } finally {
            setConsultando(false);
        }
    };

    return (
        <section id="consulta" aria-labelledby="consulta-titulo" className="relative z-10 mx-auto -mt-6 max-w-3xl scroll-mt-24 px-4">
            <div className="rounded-3xl bg-white p-5 shadow-[0_20px_45px_-20px_rgb(43_26_18/0.5)] ring-1 ring-[#2B1A12]/5 sm:p-6">
                <h2 id="consulta-titulo" className="text-lg font-bold">¿Cuántos puntos tienes?</h2>
                <form onSubmit={consultar} className="mt-3 flex gap-2" noValidate>
                    <label htmlFor="documento" className="sr-only">DNI, RUC, carné de extranjería o pasaporte</label>
                    <input id="documento" autoCapitalize="characters" autoComplete="off" placeholder="DNI, RUC o carné"
                        aria-invalid={error ? true : undefined} aria-describedby={error ? 'documento-error' : undefined}
                        className="h-13 min-w-0 flex-1 rounded-full border-2 border-[#2B1A12]/12 bg-[#FFF8EE] px-5 py-3 text-lg font-semibold tracking-[0.1em] tabular-nums placeholder:tracking-normal placeholder:font-medium placeholder:text-[#2B1A12]/40 focus:border-[#2B1A12]/40 focus:bg-white focus:outline-none"
                        value={documento} onChange={(e) => { setDocumento(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15)); setError(null); }} />
                    <button type="submit" disabled={consultando}
                        className="pw-foco flex shrink-0 items-center justify-center gap-2 rounded-full px-5 font-bold text-white transition-[filter] hover:brightness-110 disabled:opacity-70 sm:px-7"
                        style={{ backgroundColor: color }}>
                        {consultando && <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" />}
                        Consultar
                    </button>
                </form>
                {error && <p id="documento-error" className="mt-2 text-sm font-semibold" style={{ color }} role="alert">{error}</p>}

                <div aria-live="polite">
                    {saldo && (
                        <div key={llave.current} className="mt-5 flex items-center gap-5 border-t-2 border-dashed border-[#2B1A12]/10 pt-5">
                            <div className="pw-sello grid h-28 w-28 shrink-0 place-items-center rounded-[24px] p-2 shadow-[0_6px_0_rgb(43_26_18/0.18)]" style={{ backgroundColor: color }} aria-hidden="true">
                                <div className="grid h-full w-full place-items-center rounded-[18px] border-2 border-white/80 text-center text-white">
                                    <div>
                                        <p className="pw-display text-4xl leading-none tabular-nums">{numero.format(saldo.puntos)}</p>
                                        <p className="mt-1 text-xs font-semibold text-[#F6C744]">puntos</p>
                                    </div>
                                </div>
                            </div>
                            <div className="min-w-0">
                                {saldo.puntos > 0 ? (
                                    <>
                                        <p className="text-lg font-bold leading-snug">{saldo.nombre ? `${saldo.nombre}, tienes ${numero.format(saldo.puntos)} puntos.` : `Tienes ${numero.format(saldo.puntos)} puntos.`}</p>
                                        <a href="#promos" className="mt-1 inline-block text-sm font-bold underline underline-offset-4" style={{ color }}>Ver qué te alcanza</a>
                                    </>
                                ) : (
                                    <>
                                        <p className="text-lg font-bold leading-snug">Todavía no tienes puntos.</p>
                                        <p className="mt-1 text-sm text-[#2B1A12]/70">Da este DNI al pagar tu próxima compra y empezarás a sumar.</p>
                                    </>
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

/** Una promo como cupón troquelado: foto arriba, corte punteado, datos abajo. */
function Cupon({ premio, puntos, color }) {
    const alcanza = puntos !== null && puntos >= premio.puntos;
    const avance = puntos === null ? null : Math.min(100, Math.round((puntos / premio.puntos) * 100));

    return (
        <article className="pw-cupon flex h-full flex-col bg-white" style={{ '--corte': 'calc(11.5rem + 1px)' }}>
            <div className="relative h-[11.5rem] overflow-hidden">
                <Foto premio={premio} color={color} />
                {premio.ultimas !== null && premio.ultimas !== undefined && (
                    <span className="absolute left-3 top-3 rounded-full bg-[#2B1A12] px-3 py-1 text-xs font-bold text-white">¡Quedan {premio.ultimas}!</span>
                )}
                {alcanza && <span className="absolute right-3 top-3 inline-flex items-center gap-1 rounded-full bg-[#1F7A4D] px-3 py-1 text-xs font-bold text-white"><Check className="h-3.5 w-3.5" aria-hidden="true" />Te alcanza</span>}
            </div>
            <div className="pw-troquel mx-4" aria-hidden="true" />
            <div className="flex flex-1 flex-col p-4 pt-3">
                <h3 className="text-base font-bold leading-snug">{premio.nombre}</h3>
                {premio.descripcion && <p className="mt-1 line-clamp-2 text-sm text-[#2B1A12]/65">{premio.descripcion}</p>}
                <div className="mt-auto flex items-end justify-between gap-2 pt-3">
                    <p className="pw-display text-3xl leading-none tabular-nums" style={{ color }}>{numero.format(premio.puntos)}<span className="ml-1 font-sans text-sm font-bold text-[#2B1A12]/60">pts</span></p>
                    <a href="#consulta" className="pw-foco grid h-10 w-10 place-items-center rounded-full text-white" style={{ backgroundColor: color }} aria-label={`Consultar si me alcanza para ${premio.nombre}`}><Plus className="h-5 w-5" aria-hidden="true" /></a>
                </div>
                {avance !== null && !alcanza && (
                    <div className="mt-3">
                        <div className="h-1.5 overflow-hidden rounded-full bg-[#2B1A12]/10" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={avance} aria-label={`Avance hacia ${premio.nombre}`}>
                            <div className="h-full rounded-full" style={{ width: `${avance}%`, backgroundColor: color }} />
                        </div>
                        <p className="mt-1.5 text-xs font-semibold text-[#2B1A12]/70">Te faltan {numero.format(premio.puntos - puntos)} puntos</p>
                    </div>
                )}
            </div>
        </article>
    );
}

function Promos({ premios, puntos, color }) {
    const [filtro, setFiltro] = useState('todas');
    const lista = filtro === 'alcanzan' && puntos !== null ? premios.filter((p) => puntos >= p.puntos) : premios;
    const { carril, indice, ir } = useCarril(lista.length);
    const alcanzables = puntos === null ? 0 : premios.filter((p) => puntos >= p.puntos).length;

    return (
        <section id="promos" aria-labelledby="promos-titulo" className="mx-auto max-w-6xl scroll-mt-24 px-4">
            <div className="flex items-end justify-between gap-3">
                <div>
                    <h2 id="promos-titulo" className="pw-display text-4xl sm:text-5xl">Promos para canjear</h2>
                    <p className="mt-1 text-[#2B1A12]/70">Pídelas en caja con tu DNI.</p>
                </div>
                {lista.length > 2 && <div className="hidden sm:block"><Flechas indice={indice} total={lista.length} ir={ir} etiqueta="Promo" /></div>}
            </div>

            {puntos !== null && premios.length > 0 && (
                <div className="mt-4 flex gap-2" role="group" aria-label="Filtrar promos">
                    {[['todas', `Todas (${premios.length})`], ['alcanzan', `Te alcanzan (${alcanzables})`]].map(([clave, texto]) => (
                        <button key={clave} type="button" aria-pressed={filtro === clave} onClick={() => { setFiltro(clave); ir(0); }}
                            className={`pw-foco rounded-full px-4 py-2 text-sm font-bold ${filtro === clave ? 'text-white' : 'bg-white text-[#2B1A12] ring-1 ring-[#2B1A12]/15'}`}
                            style={filtro === clave ? { backgroundColor: '#2B1A12' } : undefined}>{texto}</button>
                    ))}
                </div>
            )}

            {premios.length === 0 ? (
                <p className="mt-6 max-w-prose text-[#2B1A12]/75">Pronto publicaremos las promos. Mientras tanto, tus compras con DNI ya suman puntos.</p>
            ) : lista.length === 0 ? (
                <p className="mt-6 max-w-prose text-[#2B1A12]/75">Aún no te alcanza para ninguna. Sigue sumando: cada sol de tu compra es un punto.</p>
            ) : (
                <>
                    <ul ref={carril} className="pw-carril -mx-4 mt-6 flex scroll-px-4 gap-4 overflow-x-auto px-4 pb-4 drop-shadow-[0_10px_18px_rgb(43_26_18/0.14)]">
                        {lista.map((premio) => (
                            <li key={premio.id_premio} className="w-[72%] shrink-0 sm:w-[44%] lg:w-[calc((100%-3rem)/4)]">
                                <Cupon premio={premio} puntos={puntos} color={color} />
                            </li>
                        ))}
                    </ul>
                    <div className="mt-2 sm:hidden"><Puntos3 total={lista.length} indice={indice} ir={ir} color={color} /></div>
                </>
            )}
        </section>
    );
}

const PASOS = [
    ['Paga con tu DNI', 'Pide que tu boleta salga a tu nombre.'],
    ['Suma puntos', 'Cada sol de tu compra es un punto.'],
    ['Canjea en caja', 'Elige tu promo y muestra tu DNI.'],
];

function ComoFunciona({ color, onCompartir }) {
    return (
        <section aria-labelledby="como-titulo" className="mx-auto max-w-6xl px-4">
            <FondoMarca color={color} className="rounded-[2rem] px-6 py-10 text-white sm:px-10">
                <div className="grid gap-8 md:grid-cols-[1fr_1.4fr] md:items-center">
                    <div>
                        <h2 id="como-titulo" className="pw-display text-5xl leading-[0.92] sm:text-6xl">Así de fácil.</h2>
                        <button type="button" onClick={onCompartir} className="pw-foco mt-6 inline-flex h-12 items-center gap-2 rounded-full bg-white px-6 font-bold text-[#2B1A12]">
                            <IconoWhatsApp className="h-5 w-5 text-[#1F7A4D]" />Invitar a un amigo
                        </button>
                    </div>
                    <ol className="grid gap-5 sm:grid-cols-3">
                        {PASOS.map(([titulo, texto], i) => (
                            <li key={titulo}>
                                <span className="pw-display grid h-12 w-12 place-items-center rounded-full bg-[#F6C744] text-2xl text-[#2B1A12]">{i + 1}</span>
                                <p className="mt-3 text-lg font-bold">{titulo}</p>
                                <p className="text-white/80">{texto}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            </FondoMarca>
        </section>
    );
}

function Locales({ locales, color }) {
    if (!locales.length) return null;

    return (
        <section id="locales" aria-labelledby="locales-titulo" className="mx-auto max-w-6xl scroll-mt-24 px-4">
            <h2 id="locales-titulo" className="pw-display text-4xl sm:text-5xl">Nuestros locales</h2>
            <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {locales.map((local) => (
                    <li key={local.nombre} className="flex gap-4 rounded-3xl bg-white p-5 ring-1 ring-[#2B1A12]/10">
                        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full text-white" style={{ backgroundColor: color }}><MapPin className="h-5 w-5" aria-hidden="true" /></span>
                        <div className="min-w-0">
                            <p className="text-lg font-bold">{local.nombre}</p>
                            {local.direccion && <p className="text-[#2B1A12]/75">{local.direccion}</p>}
                            {local.horario && <p className="mt-1 flex items-center gap-1.5 text-sm text-[#2B1A12]/70"><Clock className="h-4 w-4" aria-hidden="true" />{local.horario}</p>}
                            <div className="mt-3 flex flex-wrap gap-2">
                                {local.mapa && <a href={local.mapa} target="_blank" rel="noopener" className="pw-foco inline-flex h-9 items-center rounded-full px-4 text-sm font-bold text-white" style={{ backgroundColor: color }}>Cómo llegar</a>}
                                {local.telefono && <a href={`tel:${local.telefono.replace(/[^\d+]/g, '')}`} className="pw-foco inline-flex h-9 items-center gap-1.5 rounded-full px-4 text-sm font-bold ring-1 ring-[#2B1A12]/20"><Phone className="h-4 w-4" aria-hidden="true" />{local.telefono}</a>}
                            </div>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function Preguntas({ solesPorPunto }) {
    const lista = [
        ['¿Tengo que registrarme?', 'No. Solo da tu DNI, RUC, carné de extranjería o pasaporte al pagar y pide que la boleta salga a tu nombre. Los puntos se suman solos.'],
        ['¿Cuántos puntos gano?', solesPorPunto === 1 ? 'Un punto por cada sol de tu compra. Los céntimos no suman.' : `Un punto por cada S/ ${solesPorPunto} de tu compra.`],
        ['¿Los puntos vencen?', 'No. Tus puntos se quedan contigo hasta que los canjees.'],
        ['¿Cómo canjeo una promo?', 'Acércate a caja, di qué promo quieres y muestra tu DNI. Los puntos se descuentan en el momento.'],
        ['¿Suman las compras sin DNI?', 'No. Las boletas a nombre de "clientes varios" no acumulan puntos.'],
    ];

    return (
        <section aria-labelledby="preguntas-titulo" className="mx-auto max-w-3xl px-4">
            <h2 id="preguntas-titulo" className="pw-display text-4xl sm:text-5xl">Preguntas frecuentes</h2>
            <div className="mt-6 divide-y divide-[#2B1A12]/10 rounded-3xl bg-white ring-1 ring-[#2B1A12]/10">
                {lista.map(([pregunta, respuesta]) => (
                    <details key={pregunta} className="group px-5">
                        <summary className="pw-foco flex cursor-pointer items-center justify-between gap-4 rounded py-4 font-bold">
                            {pregunta}
                            <Plus className="pw-mas h-5 w-5 shrink-0 transition-transform" aria-hidden="true" />
                        </summary>
                        <p className="pb-4 text-[#2B1A12]/75">{respuesta}</p>
                    </details>
                ))}
            </div>
        </section>
    );
}

export default function Puntos({ premios = [], empresa = {}, locales = [], enlace = '', solesPorPunto = 1 }) {
    const [puntos, setPuntos] = useState(null);
    const nombre = empresa.nombre || 'Nuestro chifa';
    const color = useMemo(() => colorMarca(empresa.color), [empresa.color]);
    const portada = premios.find((p) => p.imagen_url);

    // En el celular abre el menú de compartir; si no existe, WhatsApp para elegir contacto.
    const compartir = async () => {
        const url = enlace || window.location.href;
        const texto = `¡Mira esto! 🥢 En ${nombre} cada sol de tus compras con DNI suma un punto ⭐ y los cambias por promos 🎉`;
        if (navigator.share) {
            try { await navigator.share({ title: `Club de puntos de ${nombre}`, text: texto, url }); return; } catch (err) { if (err?.name === 'AbortError') return; }
        }
        window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(`${texto} ${url}`)}`, '_blank', 'noopener');
    };

    return (
        <div className="min-h-dvh bg-[#FFF8EE] text-[#2B1A12]" style={{ fontFamily: FUENTE }}>
            <Head title={`Club de puntos de ${nombre}`}>
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link rel="stylesheet" href="https://fonts.bunny.net/css?family=bricolage-grotesque:400,500,600,700,800&display=swap" />
                <meta name="description" content={`Suma puntos en ${nombre} con tu DNI y canjéalos por promos.`} />
                <meta property="og:title" content={`Club de puntos de ${nombre}`} />
                <meta property="og:description" content="Cada sol que pagas te da un punto. Consulta tu saldo y mira las promos." />
                {(portada?.imagen_url || empresa.logo_url) && <meta property="og:image" content={portada?.imagen_url || empresa.logo_url} />}
                <meta name="theme-color" content={color} />
            </Head>
            <style>{ESTILOS}</style>

            <header className="sticky top-0 z-30 bg-white shadow-[0_1px_0_rgb(43_26_18/0.08)]">
                <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-4">
                    {empresa.logo_url
                        ? <img src={empresa.logo_url} alt="" width="40" height="40" className="h-10 w-10 rounded-full object-contain" />
                        : <span className="grid h-10 w-10 place-items-center rounded-full" style={{ backgroundColor: color }}><Wok className="w-7" /></span>}
                    <p className="pw-display truncate text-xl" style={{ color }}>{nombre}</p>
                    <nav className="ml-auto flex items-center gap-1 text-sm font-semibold" aria-label="Secciones">
                        <a href="#promos" className="pw-foco hidden rounded-full px-3 py-2 hover:bg-[#2B1A12]/5 sm:block">Promos</a>
                        {locales.length > 0 && <a href="#locales" className="pw-foco hidden rounded-full px-3 py-2 hover:bg-[#2B1A12]/5 sm:block">Locales</a>}
                        <a href="#consulta" className="pw-foco rounded-full px-4 py-2 text-white" style={{ backgroundColor: color }}>Mis puntos</a>
                    </nav>
                </div>
            </header>

            <Portada premios={premios} color={color} nombre={nombre} />

            <main className="space-y-16 pb-16 sm:space-y-20">
                <Consulta onSaldo={setPuntos} color={color} />
                <Promos premios={premios} puntos={puntos} color={color} />
                <ComoFunciona color={color} onCompartir={compartir} />
                <Locales locales={locales} color={color} />
                <Preguntas solesPorPunto={solesPorPunto} />
            </main>

            <footer className="bg-[#2B1A12] text-white/70">
                <div className="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-10 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <p className="pw-display text-2xl text-white">{nombre}</p>
                    <p>Solo mostramos tu saldo y las iniciales de tu nombre.</p>
                </div>
            </footer>
        </div>
    );
}
