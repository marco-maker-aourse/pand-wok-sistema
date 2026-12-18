import { useEffect, useState } from 'react';
import { MessageCircle, RotateCcw } from 'lucide-react';
import { Button, Field, Input, Textarea } from '@/Components/ui';

export const celularValido = (valor) => /^9\d{8}$/.test(valor);
const MAXIMO = 1000;

/**
 * Celular + mensaje editable para WhatsApp. Abre el chat de ese número con el texto
 * ya escrito (wa.me); el cajero solo pulsa Enviar en WhatsApp. `onAntesDeEnviar`
 * permite guardar el celular en la ficha del cliente antes de abrir el chat.
 */
export default function MensajeWhatsApp({ mensajeInicial = '', celularInicial = '', onAntesDeEnviar, etiqueta = 'Enviar por WhatsApp', hintCelular }) {
    const [celular, setCelular] = useState(celularInicial ?? '');
    const [mensaje, setMensaje] = useState(mensajeInicial);
    const [error, setError] = useState(null);
    const [enviando, setEnviando] = useState(false);

    useEffect(() => { setMensaje(mensajeInicial); }, [mensajeInicial]);
    useEffect(() => { setCelular(celularInicial ?? ''); }, [celularInicial]);

    const enviar = async (e) => {
        e.preventDefault();
        if (!celularValido(celular)) {
            setError('Escribe un celular de 9 dígitos que empiece con 9.');
            return;
        }
        if (!mensaje.trim()) {
            setError('Escribe el mensaje.');
            return;
        }
        setError(null);
        // La pestaña se abre antes de esperar al servidor para que el navegador no la bloquee.
        const ventana = window.open('', '_blank');
        setEnviando(true);
        try {
            await onAntesDeEnviar?.(celular);
            // api.whatsapp.com y no wa.me: la redirección de wa.me convierte los emojis en «�» en WhatsApp Web y de escritorio.
            const url = `https://api.whatsapp.com/send?phone=51${celular}&text=${encodeURIComponent(mensaje.trim())}`;
            if (ventana) ventana.location.href = url;
            else window.location.href = url;
        } catch (err) {
            ventana?.close();
            setError(err.response?.data?.errors?.celular?.[0] || err.response?.data?.message || 'No se pudo preparar el envío.');
        } finally {
            setEnviando(false);
        }
    };

    return (
        <form className="space-y-3" onSubmit={enviar} noValidate>
            <Field label="Celular (WhatsApp)" error={error} htmlFor="whatsapp-celular" hint={hintCelular}>
                <div className="flex gap-2">
                    <span className="grid h-10 place-items-center rounded-lg bg-slate-100 px-3 font-mono text-sm text-slate-600 ring-1 ring-slate-200">+51</span>
                    <Input id="whatsapp-celular" className="h-10 font-mono text-base tracking-wider" inputMode="tel" autoComplete="tel" placeholder="9XXXXXXXX"
                        value={celular} aria-invalid={error ? true : undefined}
                        onChange={(e) => { setCelular(e.target.value.replace(/\D/g, '').replace(/^51(?=9\d{8}$)/, '').slice(0, 9)); setError(null); }} />
                </div>
            </Field>
            <div>
                <div className="mb-1.5 flex items-center justify-between">
                    <label htmlFor="whatsapp-mensaje" className="text-xs font-medium text-slate-700">Mensaje</label>
                    {mensaje !== mensajeInicial && (
                        <button type="button" onClick={() => setMensaje(mensajeInicial)} className="inline-flex items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800">
                            <RotateCcw className="h-3 w-3" aria-hidden="true" />Restablecer
                        </button>
                    )}
                </div>
                <Textarea id="whatsapp-mensaje" rows={5} maxLength={MAXIMO} value={mensaje} onChange={(e) => setMensaje(e.target.value)} className="text-sm" />
                <p className="mt-1 text-right text-[11px] text-slate-400">{mensaje.length}/{MAXIMO}</p>
            </div>
            <Button type="submit" block size="lg" icon={MessageCircle} loading={enviando} disabled={!celularValido(celular)}
                className="!bg-none !bg-emerald-600 !text-white hover:!bg-emerald-700 disabled:!bg-slate-300">
                {etiqueta}
            </Button>
        </form>
    );
}
