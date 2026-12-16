import { useMemo, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { Check, Clock, Loader2, MapPin, Phone } from 'lucide-react';

/*
 * Página pública del club de puntos, con aire de web de cadena de restaurantes:
 * barra con logo, portada con la promo destacada, promos en tarjetas con foto
 * grande, consulta de saldo y locales.
 * Paleta: marca (Datos generales; por defecto laca #B3261E) · sillao #2B1A12 · crema #FFF8EE · mostaza #F6C744 (solo insignias de puntos).
 * Lo memorable: las fotos de las promos y el sello que cae con el saldo.
 */
const numero = new Intl.NumberFormat('es-PE');
const FUENTE = "'Bricolage Grotesque', ui-sans-serif, system-ui, sans-serif";
const LACA = '#B3261E';
const SILLAO = '#2B1A12';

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
@media (prefers-reduced-motion: reduce) { .pw-sello, .pw-vapor path { animation: none; } .pw-tarjeta img { transition: none !important; } }
.pw-foco:focus-visible { outline: 3px solid #F6C744; outline-offset: 3px; }
.pw-tarjeta:hover img { transform: scale(1.04); }
`;

/** Ilustración de wok con vapor; reemplaza la foto cuando una promo no tiene imagen. */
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

/** Fondo de la ilustración: patrón de nubes chinas muy tenue sobre el color de la marca. */
function FondoMarca({ color, children, className = '' }) {
    return (
        <div className={`relative grid place-items-center overflow-hidden ${className}`} style={{ backgroundColor: color }}>
            <svg className="absolute inset-0 h-full w-full opacity-[0.12]" aria-hidden="true">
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

/** Insignia de puntos, como el precio en la carta de una cadena. */
function Insignia({ puntos, grande = false }) {
    return (
        <span className={`pw-display inline-flex items-baseline gap-1 rounded-full bg-[#F6C744] text-[#2B1A12] shadow-sm ${grande ? 'px-5 py-2 text-3xl' : 'px-3 py-1 text-xl'}`}>
            {numero.format(puntos)}<span className={`font-sans font-bold ${grande ? 'text-sm' : 'text-xs'}`}>pts</span>
        </span>
    );
}

function Foto({ premio, color, className = '' }) {
    return premio.imagen_url
        ? <img src={premio.imagen_url} alt={premio.nombre} loading="lazy" decoding="async" className={`h-full w-full object-cover transition-transform duration-500 ${className}`} />
        : <FondoMarca color={color} className={`h-full w-full ${className}`}><Wok className="w-28" /></FondoMarca>;
}

/** Portada: titular a la izquierda y la promo destacada (la primera con foto) a la derecha. */
function Portada({ destacada, color, nombre }) {
    return (
        <section className="relative overflow-hidden text-white" style={{ backgroundColor: color }}>
            <div className="mx-auto grid max-w-6xl items-center gap-8 px-5 py-10 md:grid-cols-[1.1fr_1fr] md:py-16">
                <div>
                    <h1 className="pw-display text-[3.2rem] leading-[0.9] sm:text-7xl md:text-[5.4rem]">Cada sol que pagas te da un punto.</h1>
                    <p className="mt-5 max-w-md text-lg text-white/85">Da tu DNI al pagar en {nombre} y cambia tus puntos por platos y bebidas.</p>
                    <div className="mt-7 flex flex-wrap gap-3">
                        <a href="#consulta" className="pw-foco inline-flex h-12 items-center rounded-full bg-white px-6 font-bold" style={{ color }}>Ver mis puntos</a>
                        <a href="#promos" className="pw-foco inline-flex h-12 items-center rounded-full border-2 border-white/70 px-6 font-bold text-white hover:bg-white/10">Ver promos</a>
                    </div>
                </div>
                {destacada && (
                    <a href="#promos" className="pw-foco pw-tarjeta group relative block overflow-hidden rounded-3xl bg-white/10 shadow-2xl ring-1 ring-white/20">
                        <div className="aspect-[4/3] overflow-hidden"><Foto premio={destacada} color={color} /></div>
                        <div className="absolute inset-x-0 bottom-0 flex items-end justify-between gap-3 bg-gradient-to-t from-black/75 via-black/40 to-transparent p-5 pt-16">
                            <div className="min-w-0">
                                <p className="text-sm font-semibold text-white/80">Promo destacada</p>
                                <p className="pw-display line-clamp-2 text-2xl leading-tight sm:text-3xl">{destacada.nombre}</p>
                            </div>
                            <Insignia puntos={destacada.puntos} />
                        </div>
                    </a>
                )}
            </div>
        </section>
    );
}

/** Promos (premios) en tarjetas con foto grande; tras consultar, muestran cuánto falta. */
function Promos({ premios, puntos, color }) {
    const alcanzables = puntos === null ? 0 : premios.filter((p) => puntos >= p.puntos).length;

    return (
        <section id="promos" aria-labelledby="promos-titulo" className="scroll-mt-20">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="promos-titulo" className="pw-display text-4xl text-[#2B1A12] sm:text-5xl">Canjea tus puntos</h2>
                    <p className="mt-1 text-[#2B1A12]/70">Pídelo en caja con tu DNI.</p>
                </div>
                {puntos !== null && premios.length > 0 && (
                    <p className="rounded-full bg-[#2B1A12] px-4 py-1.5 text-sm font-semibold text-white">
                        {alcanzables === 0 ? 'Aún no te alcanza para ninguno' : alcanzables === 1 ? 'Te alcanza para 1 promo' : `Te alcanza para ${alcanzables} promos`}
                    </p>
                )}
            </div>

            {premios.length === 0 ? (
                <p className="mt-6 max-w-prose text-[#2B1A12]/75">Pronto publicaremos las promos. Mientras tanto, tus compras con DNI ya suman puntos.</p>
            ) : (
                <ul className="mt-7 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    {premios.map((premio) => {
                        const alcanza = puntos !== null && puntos >= premio.puntos;
                        const avance = puntos === null ? null : Math.min(100, Math.round((puntos / premio.puntos) * 100));
                        return (
                            <li key={premio.id_premio} className="pw-tarjeta flex flex-col overflow-hidden rounded-3xl bg-white shadow-[0_12px_30px_-16px_rgb(43_26_18/0.45)] ring-1 ring-[#2B1A12]/5">
                                <div className="relative aspect-[4/3] overflow-hidden">
                                    <Foto premio={premio} color={color} />
                                    <div className="absolute right-3 top-3"><Insignia puntos={premio.puntos} /></div>
                                    {premio.ultimas !== null && premio.ultimas !== undefined && (
                                        <span className="absolute left-3 top-3 rounded-full bg-[#2B1A12] px-3 py-1 text-xs font-bold text-white">¡Quedan {premio.ultimas}!</span>
                                    )}
                                </div>
                                <div className="flex flex-1 flex-col p-5">
                                    <p className="pw-display text-2xl leading-tight text-[#2B1A12]">{premio.nombre}</p>
                                    {premio.descripcion && <p className="mt-1 text-sm text-[#2B1A12]/70">{premio.descripcion}</p>}
                                    {avance !== null && (
                                        <div className="mt-auto pt-4">
                                            <div className="h-2 overflow-hidden rounded-full bg-[#2B1A12]/10" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={avance} aria-label={`Avance hacia ${premio.nombre}`}>
                                                <div className="h-full rounded-full" style={{ width: `${avance}%`, backgroundColor: alcanza ? '#1F7A4D' : color }} />
                                            </div>
                                            <p className={`mt-2 text-sm font-semibold ${alcanza ? 'text-[#1F7A4D]' : 'text-[#2B1A12]/75'}`}>
                                                {alcanza ? <span className="inline-flex items-center gap-1"><Check className="h-4 w-4" aria-hidden="true" />¡Te alcanza! Pídelo en caja.</span> : `Te faltan ${numero.format(premio.puntos - puntos)} puntos`}
                                            </p>
                                        </div>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

/** El saldo, estampado como un sello de tinta con doble borde. */
function Sello({ puntos, color }) {
    return (
        <div className="pw-sello grid h-32 w-32 shrink-0 place-items-center rounded-[26px] p-2 shadow-[0_6px_0_rgb(43_26_18/0.18)]" style={{ backgroundColor: color }} aria-hidden="true">
            <div className="grid h-full w-full place-items-center rounded-[20px] border-2 border-white/80 text-center text-white">
                <div>
                    <p className="pw-display text-5xl leading-none tabular-nums">{numero.format(puntos)}</p>
                    <p className="mt-1 text-sm font-semibold text-[#F6C744]">puntos</p>
                </div>
            </div>
        </div>
    );
}

function Consulta({ onSaldo, color }) {
    const [documento, setDocumento] = useState('');
    const [consultando, setConsultando] = useState(false);
    const [error, setError] = useState(null);
    const [saldo, setSaldo] = useState(null);
    const llave = useRef(0);

    const consultar = async (e) => {
        e.preventDefault();
        if (!/^(\d{8}|\d{11})$/.test(documento)) {
            setError('Escribe tu DNI de 8 dígitos o tu RUC de 11.');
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
        <section id="consulta" aria-labelledby="consulta-titulo" className="scroll-mt-20 rounded-3xl bg-[#2B1A12] p-6 text-white sm:p-8">
            <div className="grid gap-8 md:grid-cols-[1fr_1fr] md:items-center">
                <div>
                    <h2 id="consulta-titulo" className="pw-display text-4xl sm:text-5xl">¿Cuántos puntos tienes?</h2>
                    <p className="mt-2 text-white/70">Escribe tu DNI o RUC y mira al instante qué promos te alcanzan.</p>
                    <form onSubmit={consultar} className="mt-6 flex flex-col gap-3 sm:flex-row" noValidate>
                        <label htmlFor="documento" className="sr-only">DNI o RUC</label>
                        <input id="documento" inputMode="numeric" autoComplete="off" placeholder="DNI o RUC"
                            aria-invalid={error ? true : undefined} aria-describedby={error ? 'documento-error' : undefined}
                            className="h-14 min-w-0 flex-1 rounded-full border-0 bg-white px-6 text-xl font-semibold tracking-[0.12em] text-[#2B1A12] tabular-nums placeholder:tracking-normal placeholder:text-[#2B1A12]/40 focus:outline-none focus:ring-4 focus:ring-[#F6C744]"
                            value={documento} onChange={(e) => { setDocumento(e.target.value.replace(/\D/g, '').slice(0, 11)); setError(null); }} />
                        <button type="submit" disabled={consultando}
                            className="pw-foco flex h-14 items-center justify-center gap-2 rounded-full px-8 text-base font-bold text-white transition-[filter] hover:brightness-110 disabled:opacity-70"
                            style={{ backgroundColor: color }}>
                            {consultando && <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" />}
                            Consultar
                        </button>
                    </form>
                    {error && <p id="documento-error" className="mt-3 text-sm font-semibold text-[#F6C744]" role="alert">{error}</p>}
                </div>

                <div aria-live="polite" className="min-h-0">
                    {saldo ? (
                        <div key={llave.current} className="flex items-center gap-5 rounded-2xl bg-white/5 p-5 ring-1 ring-white/10">
                            <Sello puntos={saldo.puntos} color={color} />
                            <div className="min-w-0">
                                {saldo.puntos > 0 ? (
                                    <>
                                        <p className="text-xl font-bold leading-snug">{saldo.nombre ? `${saldo.nombre}, tienes ${numero.format(saldo.puntos)} puntos.` : `Tienes ${numero.format(saldo.puntos)} puntos.`}</p>
                                        <a href="#promos" className="mt-2 inline-block text-sm font-semibold text-[#F6C744] underline underline-offset-4">Ver qué te alcanza</a>
                                    </>
                                ) : (
                                    <>
                                        <p className="text-xl font-bold leading-snug">Todavía no tienes puntos.</p>
                                        <p className="mt-1 text-sm text-white/70">Da este DNI al pagar tu próxima compra y empezarás a sumar.</p>
                                    </>
                                )}
                            </div>
                        </div>
                    ) : (
                        <ol className="space-y-4">
                            {PASOS.map(([titulo, texto], i) => (
                                <li key={titulo} className="flex gap-4">
                                    <span className="pw-display grid h-11 w-11 shrink-0 place-items-center rounded-full bg-[#F6C744] text-xl text-[#2B1A12]">{i + 1}</span>
                                    <div><p className="font-bold">{titulo}</p><p className="text-white/70">{texto}</p></div>
                                </li>
                            ))}
                        </ol>
                    )}
                </div>
            </div>
        </section>
    );
}

const PASOS = [
    ['Paga con tu DNI', 'Pide que tu boleta salga a tu nombre.'],
    ['Suma puntos', 'Cada sol de tu compra es un punto.'],
    ['Canjea en caja', 'Elige tu promo y muestra tu DNI.'],
];

/** Dónde canjear: datos de cada sucursal registrada en el sistema. */
function Locales({ locales, color }) {
    if (!locales.length) return null;

    return (
        <section id="locales" aria-labelledby="locales-titulo" className="scroll-mt-20">
            <h2 id="locales-titulo" className="pw-display text-4xl text-[#2B1A12] sm:text-5xl">Nuestros locales</h2>
            <ul className="mt-7 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {locales.map((local) => (
                    <li key={local.nombre} className="flex flex-col rounded-3xl bg-white p-6 ring-1 ring-[#2B1A12]/10">
                        <span className="grid h-11 w-11 place-items-center rounded-full text-white" style={{ backgroundColor: color }}><MapPin className="h-5 w-5" aria-hidden="true" /></span>
                        <p className="pw-display mt-4 text-2xl text-[#2B1A12]">{local.nombre}</p>
                        {local.direccion && <p className="mt-1 text-[#2B1A12]/75">{local.direccion}</p>}
                        {local.horario && <p className="mt-2 flex items-center gap-1.5 text-sm text-[#2B1A12]/70"><Clock className="h-4 w-4" aria-hidden="true" />{local.horario}</p>}
                        <div className="mt-auto flex flex-wrap gap-2 pt-5">
                            {local.mapa && <a href={local.mapa} target="_blank" rel="noopener" className="pw-foco inline-flex h-10 items-center rounded-full px-5 text-sm font-bold text-white" style={{ backgroundColor: color }}>Cómo llegar</a>}
                            {local.telefono && <a href={`tel:${local.telefono.replace(/[^\d+]/g, '')}`} className="pw-foco inline-flex h-10 items-center gap-1.5 rounded-full border-2 border-[#2B1A12]/15 px-4 text-sm font-bold text-[#2B1A12] hover:border-[#2B1A12]/40"><Phone className="h-4 w-4" aria-hidden="true" />{local.telefono}</a>}
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function Puntos({ premios = [], empresa = {}, locales = [], enlace = '' }) {
    const [puntos, setPuntos] = useState(null);
    const nombre = empresa.nombre || 'Nuestro chifa';
    const color = useMemo(() => colorMarca(empresa.color), [empresa.color]);
    const destacada = premios.find((p) => p.imagen_url) ?? premios[0] ?? null;

    // En el celular abre el menú de compartir; si no existe, WhatsApp para elegir contacto.
    const compartir = async () => {
        const url = enlace || window.location.href;
        const texto = `Junta puntos en ${nombre}: cada sol de tus compras con DNI suma un punto y se cambian por promos.`;
        if (navigator.share) {
            try { await navigator.share({ title: `Club de puntos de ${nombre}`, text: texto, url }); return; } catch (err) { if (err?.name === 'AbortError') return; }
        }
        window.open(`https://wa.me/?text=${encodeURIComponent(`${texto} ${url}`)}`, '_blank', 'noopener');
    };

    return (
        <div className="min-h-dvh bg-[#FFF8EE] text-[#2B1A12]" style={{ fontFamily: FUENTE }}>
            <Head title={`Club de puntos de ${nombre}`}>
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link rel="stylesheet" href="https://fonts.bunny.net/css?family=bricolage-grotesque:400,500,600,700,800&display=swap" />
                <meta name="description" content={`Suma puntos en ${nombre} con tu DNI y canjéalos por promos.`} />
                <meta property="og:title" content={`Club de puntos de ${nombre}`} />
                <meta property="og:description" content="Cada sol que pagas te da un punto. Consulta tu saldo y mira las promos." />
                {(destacada?.imagen_url || empresa.logo_url) && <meta property="og:image" content={destacada?.imagen_url || empresa.logo_url} />}
                <meta name="theme-color" content={color} />
            </Head>
            <style>{ESTILOS}</style>

            <header className="sticky top-0 z-30 bg-white/95 shadow-sm backdrop-blur">
                <div className="mx-auto flex h-16 max-w-6xl items-center gap-3 px-5">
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

            <Portada destacada={destacada} color={color} nombre={nombre} />

            <main className="mx-auto max-w-6xl space-y-16 px-5 py-14 sm:space-y-20">
                <Promos premios={premios} puntos={puntos} color={color} />
                <Consulta onSaldo={setPuntos} color={color} />
                <Locales locales={locales} color={color} />

                <section className="flex flex-col items-center gap-4 rounded-3xl border-2 border-dashed border-[#2B1A12]/15 p-8 text-center">
                    <p className="pw-display text-3xl">¿Tienes un amigo que siempre pide chaufa?</p>
                    <button type="button" onClick={compartir} className="pw-foco inline-flex h-12 items-center gap-2 rounded-full bg-[#1F7A4D] px-6 font-bold text-white hover:brightness-110">
                        <IconoWhatsApp className="h-5 w-5" />Invítalo al club
                    </button>
                </section>
            </main>

            <footer className="text-white/70" style={{ backgroundColor: SILLAO }}>
                <div className="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-10 text-sm sm:flex-row sm:justify-between">
                    <p className="font-bold text-white">{nombre}</p>
                    <div>
                        <p>Los puntos no vencen. Para canjear, acércate a caja con tu DNI.</p>
                        <p>Solo mostramos tu saldo y las iniciales de tu nombre.</p>
                    </div>
                </div>
            </footer>
        </div>
    );
}
