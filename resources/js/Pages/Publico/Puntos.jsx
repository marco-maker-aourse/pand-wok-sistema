import { useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { Check, Loader2 } from 'lucide-react';

/*
 * Página pública del club de puntos de un chifa.
 * Dirección: fachada de chifa (franja de laca roja) y tarjeta de sellos.
 * Paleta: laca #B3261E · jade #1F6F5C · papel #F3F6F2 · sillao #3A2418 · oro #D9A21B (solo en el sello).
 * Lo memorable es el sello rojo que "cae" con el saldo; todo lo demás es sobrio.
 */
const numero = new Intl.NumberFormat('es-PE');
const FUENTE = "'Bricolage Grotesque', ui-sans-serif, system-ui, sans-serif";

const ESTILOS = `
.pw-display { font-family: ${FUENTE}; font-variation-settings: 'wdth' 75, 'opsz' 96; font-weight: 800; letter-spacing: -0.02em; }
@keyframes pw-sello {
  0%   { opacity: 0; transform: rotate(-8deg) scale(1.7); }
  60%  { opacity: 1; transform: rotate(-8deg) scale(0.94); }
  100% { opacity: 1; transform: rotate(-8deg) scale(1); }
}
.pw-sello { transform: rotate(-8deg); animation: pw-sello 420ms cubic-bezier(.2,.9,.3,1.2) both; }
@media (prefers-reduced-motion: reduce) { .pw-sello { animation: none; } }
.pw-guia { background-image: radial-gradient(circle, rgb(58 36 24 / .35) 1px, transparent 1.3px); background-size: 7px 3px; background-repeat: repeat-x; background-position: left center; }
`;

/** El saldo, estampado como un sello de tinta roja con doble borde. */
function Sello({ puntos }) {
    return (
        <div className="pw-sello grid h-36 w-36 shrink-0 place-items-center rounded-[28px] bg-[#B3261E] p-2 shadow-[0_6px_0_rgb(58_36_24/0.18)]" aria-hidden="true">
            <div className="grid h-full w-full place-items-center rounded-[22px] border-2 border-[#F3F6F2]/80 text-center text-[#F3F6F2]">
                <div>
                    <p className="pw-display text-5xl leading-none tabular-nums">{numero.format(puntos)}</p>
                    <p className="mt-1 text-sm font-semibold text-[#F6D77A]">puntos</p>
                </div>
            </div>
        </div>
    );
}

function Consulta({ onSaldo }) {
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
        <section aria-labelledby="consulta-titulo" className="rounded-[20px] bg-white p-5 shadow-[0_18px_40px_-18px_rgb(58_36_24/0.45)] ring-1 ring-[#3A2418]/10 sm:p-6">
            <h2 id="consulta-titulo" className="text-lg font-bold text-[#3A2418]">Consulta tus puntos</h2>
            <form onSubmit={consultar} className="mt-4 space-y-3" noValidate>
                <label htmlFor="documento" className="block text-sm font-medium text-[#3A2418]/80">DNI o RUC</label>
                <input id="documento" inputMode="numeric" autoComplete="off" placeholder="12345678"
                    aria-invalid={error ? true : undefined} aria-describedby={error ? 'documento-error' : undefined}
                    className="block h-14 w-full rounded-xl border-2 border-[#3A2418]/15 bg-[#F3F6F2] px-4 text-2xl font-semibold tracking-[0.18em] text-[#3A2418] tabular-nums placeholder:text-[#3A2418]/25 focus:border-[#1F6F5C] focus:bg-white focus:ring-0"
                    value={documento} onChange={(e) => { setDocumento(e.target.value.replace(/\D/g, '').slice(0, 11)); setError(null); }} />
                {error && <p id="documento-error" className="text-sm font-medium text-[#B3261E]" role="alert">{error}</p>}
                <button type="submit" disabled={consultando}
                    className="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-[#B3261E] text-base font-bold text-white transition-colors hover:bg-[#9A1F18] focus-visible:outline focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#1F6F5C] disabled:opacity-70">
                    {consultando && <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" />}
                    Ver mis puntos
                </button>
            </form>

            <div aria-live="polite">
                {saldo && (
                    <div key={llave.current} className="mt-6 flex items-center gap-5 border-t border-dashed border-[#3A2418]/20 pt-6">
                        <Sello puntos={saldo.puntos} />
                        <div className="min-w-0 text-[#3A2418]">
                            {saldo.puntos > 0 ? (
                                <>
                                    <p className="text-lg font-bold leading-snug">{saldo.nombre ? `${saldo.nombre}, tienes ${numero.format(saldo.puntos)} puntos.` : `Tienes ${numero.format(saldo.puntos)} puntos.`}</p>
                                    <p className="mt-1 text-sm text-[#3A2418]/70">Revisa en la lista qué premios te alcanzan.</p>
                                </>
                            ) : (
                                <>
                                    <p className="text-lg font-bold leading-snug">Todavía no tienes puntos.</p>
                                    <p className="mt-1 text-sm text-[#3A2418]/70">Da este DNI al pagar tu próxima compra y empezarás a sumar.</p>
                                </>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}

/** Los premios se leen como la carta del chifa: nombre, guía punteada y precio en puntos. */
function Carta({ premios, puntos }) {
    const alcanzables = puntos === null ? 0 : premios.filter((p) => puntos >= p.puntos).length;

    return (
        <section aria-labelledby="premios-titulo">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <h2 id="premios-titulo" className="pw-display text-4xl text-[#3A2418]">Premios</h2>
                {puntos !== null && premios.length > 0 && (
                    <p className="text-sm font-medium text-[#1F6F5C]">
                        {alcanzables === 0 ? 'Aún no te alcanza para ninguno.' : alcanzables === 1 ? 'Te alcanza para 1 premio.' : `Te alcanza para ${alcanzables} premios.`}
                    </p>
                )}
            </div>

            {premios.length === 0 ? (
                <p className="mt-6 max-w-prose text-[#3A2418]/75">Pronto publicaremos los premios. Mientras tanto, tus compras con DNI ya suman puntos.</p>
            ) : (
                <ul className="mt-5 divide-y divide-[#3A2418]/10 border-y-2 border-[#3A2418]">
                    {premios.map((premio) => {
                        const alcanza = puntos !== null && puntos >= premio.puntos;
                        const avance = puntos === null ? null : Math.min(100, Math.round((puntos / premio.puntos) * 100));
                        return (
                            <li key={premio.id_premio} className="py-4">
                                <div className="flex items-baseline gap-3">
                                    <p className="text-lg font-bold text-[#3A2418]">{premio.nombre}</p>
                                    <span className="pw-guia h-3 min-w-6 flex-1 self-center" aria-hidden="true" />
                                    <p className="shrink-0 text-lg font-bold tabular-nums text-[#B3261E]">{numero.format(premio.puntos)}<span className="ml-1 text-sm font-semibold text-[#3A2418]/60">pts</span></p>
                                </div>
                                {premio.descripcion && <p className="mt-0.5 max-w-prose text-sm text-[#3A2418]/70">{premio.descripcion}</p>}
                                {premio.ultimas !== null && <p className="mt-1 text-sm font-medium text-[#B3261E]">Quedan {premio.ultimas}.</p>}
                                {avance !== null && (
                                    <div className="mt-2.5 flex items-center gap-3">
                                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-[#3A2418]/10" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={avance} aria-label={`Avance hacia ${premio.nombre}`}>
                                            <div className="h-full rounded-full bg-[#1F6F5C]" style={{ width: `${avance}%` }} />
                                        </div>
                                        <p className="w-36 shrink-0 text-right text-sm font-medium text-[#1F6F5C]">
                                            {alcanza ? <span className="inline-flex items-center gap-1"><Check className="h-4 w-4" aria-hidden="true" />Te alcanza</span> : `Te faltan ${numero.format(premio.puntos - puntos)}`}
                                        </p>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

const PASOS = [
    ['Paga con tu DNI', 'Pide que tu boleta salga a tu nombre.'],
    ['Suma puntos', 'Cada sol de tu compra es un punto.'],
    ['Canjea en caja', 'Elige tu premio y muestra tu DNI.'],
];

/** Pasos reales en orden; sobre la franja roja usan el color del papel. */
function Pasos({ sobreRojo = false, className = '' }) {
    const tono = sobreRojo ? 'border-[#F3F6F2]/70 text-[#F3F6F2]' : 'border-[#1F6F5C] text-[#1F6F5C]';
    return (
        <ol className={`space-y-5 ${className}`}>
            {PASOS.map(([titulo, texto], i) => (
                <li key={titulo} className="flex gap-4">
                    <span className={`pw-display grid h-10 w-10 shrink-0 place-items-center rounded-full border-2 text-xl ${tono}`}>{i + 1}</span>
                    <div>
                        <p className="font-bold">{titulo}</p>
                        <p className={sobreRojo ? 'text-[#F3F6F2]/75' : 'text-[#3A2418]/70'}>{texto}</p>
                    </div>
                </li>
            ))}
        </ol>
    );
}

export default function Puntos({ premios = [], empresa = {}, solesPorPunto = 1 }) {
    const [puntos, setPuntos] = useState(null);
    const nombre = empresa.nombre || 'Nuestro chifa';

    return (
        <div className="min-h-dvh bg-[#F3F6F2] text-[#3A2418]" style={{ fontFamily: FUENTE }}>
            <Head title={`Club de puntos de ${nombre}`}>
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link rel="stylesheet" href="https://fonts.bunny.net/css?family=bricolage-grotesque:400,500,600,700,800&display=swap" />
                <meta name="description" content={`Suma puntos en ${nombre} con tu DNI y canjéalos por premios.`} />
                <meta name="theme-color" content="#B3261E" />
            </Head>
            <style>{ESTILOS}</style>

            {/* La franja roja es la fachada del local; la consulta se monta sobre su borde. */}
            <header className="bg-[#B3261E] pb-28 text-[#F3F6F2] md:pb-32">
                <div className="mx-auto max-w-5xl px-5 pt-6">
                    <div className="flex items-center gap-3">
                        {empresa.logo_url && <img src={empresa.logo_url} alt="" className="h-11 w-11 rounded-full bg-white object-contain p-0.5" />}
                        <p className="text-base font-bold">{nombre}</p>
                    </div>
                    <div className="mt-10 md:grid md:grid-cols-[1fr_17rem] md:items-end md:gap-12">
                        <div>
                            <h1 className="pw-display max-w-[12ch] text-[3.4rem] leading-[0.92] sm:text-7xl md:text-[5.6rem]">
                                Cada sol que pagas te da un punto.
                            </h1>
                            <p className="mt-5 max-w-md text-lg text-[#F3F6F2]/85">
                                Da tu DNI al pagar y cambia tus puntos por platos y bebidas{solesPorPunto !== 1 ? ` (S/ ${solesPorPunto} = 1 punto)` : ''}.
                            </p>
                        </div>
                        <Pasos sobreRojo className="hidden md:block" />
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-5xl px-5">
                <div className="-mt-20 grid gap-12 md:-mt-24 md:grid-cols-[minmax(0,24rem)_1fr] md:items-start md:gap-14">
                    <div className="md:sticky md:top-6">
                        <Consulta onSaldo={setPuntos} />
                    </div>
                    <Pasos className="md:hidden" />
                    <div className="md:pt-32">
                        <Carta premios={premios} puntos={puntos} />
                    </div>
                </div>
            </main>

            <footer className="mx-auto mt-16 max-w-5xl px-5 pb-10 text-sm text-[#3A2418]/65">
                <p>Los puntos no vencen. Para canjear, acércate a caja con tu DNI.</p>
                <p className="mt-1">Solo mostramos tu saldo y las iniciales de tu nombre.</p>
            </footer>
        </div>
    );
}
