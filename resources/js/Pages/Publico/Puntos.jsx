import { useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { Gift, Loader2, Search, Sparkles, Star, Store, UtensilsCrossed } from 'lucide-react';

const numero = new Intl.NumberFormat('es-PE');

function Paso({ n, titulo, texto }) {
    return (
        <li className="flex gap-3">
            <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-red-600 text-sm font-bold text-white">{n}</span>
            <div>
                <p className="font-semibold text-slate-900">{titulo}</p>
                <p className="text-sm text-slate-600">{texto}</p>
            </div>
        </li>
    );
}

/** Página pública del programa de puntos: premios y consulta de saldo por DNI. */
export default function Puntos({ premios = [], empresa = {}, solesPorPunto = 1 }) {
    const [documento, setDocumento] = useState('');
    const [consultando, setConsultando] = useState(false);
    const [error, setError] = useState(null);
    const [saldo, setSaldo] = useState(null);

    const consultar = async (e) => {
        e.preventDefault();
        if (!/^(\d{8}|\d{11})$/.test(documento)) {
            setError('Escribe tu DNI (8 dígitos) o RUC (11 dígitos).');
            return;
        }
        setConsultando(true); setError(null);
        try {
            const { data } = await axios.post('/puntos/consulta', { documento });
            setSaldo(data.data);
        } catch (err) {
            setError(err.response?.status === 429
                ? 'Hiciste muchas consultas seguidas. Espera un minuto e inténtalo de nuevo.'
                : err.response?.data?.errors?.documento?.[0] || 'No pudimos consultar tus puntos. Inténtalo más tarde.');
        } finally {
            setConsultando(false);
        }
    };

    const puntos = saldo?.puntos ?? null;

    return (
        <div className="min-h-dvh bg-gradient-to-b from-red-50 via-white to-amber-50 text-slate-800">
            <Head title={`Puntos ${empresa.nombre ?? ''}`.trim()} />

            <header className="mx-auto flex max-w-5xl items-center gap-3 px-5 pt-6">
                {empresa.logo_url
                    ? <img src={empresa.logo_url} alt="" className="h-12 w-12 rounded-xl object-contain ring-1 ring-red-100" />
                    : <span className="grid h-12 w-12 place-items-center rounded-xl bg-red-600 text-white"><UtensilsCrossed className="h-6 w-6" aria-hidden="true" /></span>}
                <div>
                    <p className="text-lg font-bold leading-tight text-slate-900">{empresa.nombre}</p>
                    <p className="text-xs font-medium uppercase tracking-wider text-red-700">Club de puntos</p>
                </div>
            </header>

            <main className="mx-auto max-w-5xl space-y-10 px-5 py-8">
                <section className="grid items-center gap-8 md:grid-cols-[1.1fr_1fr]">
                    <div className="space-y-5">
                        <h1 className="text-3xl font-extrabold leading-tight text-slate-900 sm:text-4xl">
                            Cada <span className="text-red-600">S/ {solesPorPunto}</span> que pagas<br />te da <span className="text-amber-600">1 punto</span>.
                        </h1>
                        <p className="text-slate-600">Da tu DNI al pagar, junta puntos y cámbialos por premios en cualquiera de nuestros locales.</p>
                        <ol className="space-y-3">
                            <Paso n={1} titulo="Pide con tu DNI" texto="Pide que tu boleta salga a tu nombre." />
                            <Paso n={2} titulo="Suma puntos" texto={`Ganas 1 punto por cada S/ ${solesPorPunto} de tu compra.`} />
                            <Paso n={3} titulo="Canjea en caja" texto="Dile al cajero qué premio quieres. Tus puntos no vencen." />
                        </ol>
                    </div>

                    <div className="rounded-3xl bg-white p-6 shadow-xl shadow-red-100 ring-1 ring-red-100">
                        <p className="flex items-center gap-2 font-semibold text-slate-900"><Star className="h-5 w-5 text-amber-500" aria-hidden="true" />¿Cuántos puntos tengo?</p>
                        <form onSubmit={consultar} className="mt-4 space-y-3" noValidate>
                            <label htmlFor="dni" className="sr-only">DNI o RUC</label>
                            <input id="dni" inputMode="numeric" autoComplete="off" placeholder="Escribe tu DNI"
                                className="block h-12 w-full rounded-xl border-slate-200 text-center font-mono text-xl tracking-[0.3em] focus:border-red-500 focus:ring-red-500"
                                value={documento} onChange={(e) => { setDocumento(e.target.value.replace(/\D/g, '').slice(0, 11)); setError(null); }} />
                            <button type="submit" disabled={consultando}
                                className="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-red-600 font-semibold text-white transition hover:bg-red-700 disabled:opacity-60">
                                {consultando ? <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" /> : <Search className="h-5 w-5" aria-hidden="true" />}
                                Consultar mis puntos
                            </button>
                        </form>
                        {error && <p className="mt-3 text-sm text-red-700" role="alert">{error}</p>}
                        {saldo && (
                            <div className="mt-5 rounded-2xl bg-gradient-to-br from-amber-400 to-red-500 p-5 text-center text-white" role="status">
                                {saldo.nombre && <p className="text-sm font-medium tracking-wide opacity-90">{saldo.nombre}</p>}
                                <p className="mt-1 text-5xl font-extrabold tabular-nums">{numero.format(saldo.puntos)}</p>
                                <p className="text-sm font-medium">puntos disponibles</p>
                                {saldo.puntos === 0 && <p className="mt-2 text-xs opacity-90">Aún no tienes puntos. ¡Da tu DNI en tu próxima compra!</p>}
                            </div>
                        )}
                        <p className="mt-4 text-center text-[11px] text-slate-400">Solo mostramos tu saldo; tus datos personales no se publican.</p>
                    </div>
                </section>

                <section>
                    <h2 className="mb-4 flex items-center gap-2 text-xl font-bold text-slate-900"><Gift className="h-5 w-5 text-red-600" aria-hidden="true" />Premios</h2>
                    {premios.length === 0 ? (
                        <p className="rounded-2xl bg-white p-6 text-center text-slate-500 ring-1 ring-slate-100">Muy pronto publicaremos los premios. ¡Ve juntando puntos!</p>
                    ) : (
                        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {premios.map((premio) => {
                                const avance = puntos === null ? null : Math.min(100, Math.round((puntos / premio.puntos) * 100));
                                const alcanza = puntos !== null && puntos >= premio.puntos;
                                return (
                                    <li key={premio.id_premio} className={`flex flex-col rounded-2xl bg-white p-5 shadow-sm ring-1 ${alcanza ? 'ring-2 ring-emerald-400' : 'ring-slate-100'}`}>
                                        <div className="flex items-start justify-between gap-3">
                                            <span className="grid h-11 w-11 place-items-center rounded-xl bg-red-50 text-red-600"><Gift className="h-5 w-5" aria-hidden="true" /></span>
                                            <span className="rounded-full bg-amber-100 px-3 py-1 text-sm font-bold tabular-nums text-amber-800">{numero.format(premio.puntos)} pts</span>
                                        </div>
                                        <p className="mt-3 font-semibold text-slate-900">{premio.nombre}</p>
                                        {premio.descripcion && <p className="mt-1 text-sm text-slate-500">{premio.descripcion}</p>}
                                        {premio.ultimas !== null && <p className="mt-2 text-xs font-medium text-red-600">¡Quedan {premio.ultimas}!</p>}
                                        {avance !== null && (
                                            <div className="mt-auto pt-4">
                                                <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                                                    <div className={`h-full rounded-full ${alcanza ? 'bg-emerald-500' : 'bg-amber-400'}`} style={{ width: `${avance}%` }} />
                                                </div>
                                                <p className={`mt-1.5 text-xs font-medium ${alcanza ? 'text-emerald-700' : 'text-slate-500'}`}>
                                                    {alcanza ? <span className="inline-flex items-center gap-1"><Sparkles className="h-3.5 w-3.5" aria-hidden="true" />¡Ya puedes canjearlo!</span> : `Te faltan ${numero.format(premio.puntos - puntos)} puntos`}
                                                </p>
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </section>
            </main>

            <footer className="border-t border-red-100 py-6 text-center text-xs text-slate-500">
                <p className="flex items-center justify-center gap-1.5"><Store className="h-3.5 w-3.5" aria-hidden="true" />Canje presencial en caja presentando tu DNI.</p>
            </footer>
        </div>
    );
}
