import { useEffect, useState } from 'react';
import axios from 'axios';
import { Check, Copy, Download, FileText, Loader2, MessageCircle, Share2 } from 'lucide-react';
import { Button, Dialog, Field, Input, buttonClasses, toast } from '@/Components/ui';

const celularValido = (valor) => /^9\d{8}$/.test(valor);

/**
 * Envía el PDF del comprobante por WhatsApp sin API de pago:
 * - "Enviar al número": abre el chat de ese celular con un mensaje y un enlace firmado al PDF.
 * - "Compartir PDF": en equipos que lo permiten, manda el archivo mismo (se elige el contacto en WhatsApp).
 */
export default function EnviarComprobante({ venta, abierto, onCerrar }) {
    const [preparado, setPreparado] = useState(null);
    const [archivo, setArchivo] = useState(null);
    const [cargando, setCargando] = useState(false);
    const [error, setError] = useState(null);
    const [celular, setCelular] = useState('');
    const [errorCelular, setErrorCelular] = useState(null);
    const [enviando, setEnviando] = useState(false);
    const [copiado, setCopiado] = useState(false);
    const idVenta = venta?.id_venta;

    useEffect(() => {
        if (!abierto || !idVenta) return undefined;
        let vigente = true;
        setPreparado(null); setArchivo(null); setError(null); setErrorCelular(null); setCelular(''); setCopiado(false);
        setCargando(true);
        (async () => {
            try {
                const { data } = await axios.post(`/ventas/${idVenta}/enviar`);
                if (!vigente) return;
                setPreparado(data);
                setCelular(data.celular_sugerido ?? '');
                // El archivo se descarga de antemano: compartir debe ocurrir justo al tocar el botón.
                const { data: blob } = await axios.get(`/ventas/${idVenta}/archivo/pdf`, { responseType: 'blob' });
                if (vigente) setArchivo(new File([blob], data.archivo, { type: 'application/pdf' }));
            } catch (err) {
                if (vigente) setError(err.response?.data?.message || 'No se pudo preparar el PDF del comprobante.');
            } finally {
                if (vigente) setCargando(false);
            }
        })();
        return () => { vigente = false; };
    }, [abierto, idVenta]);

    const puedeCompartirArchivo = Boolean(archivo && navigator.canShare?.({ files: [archivo] }));

    const enviarAlNumero = async () => {
        if (!celularValido(celular)) {
            setErrorCelular('Escribe un celular de 9 dígitos que empiece con 9.');
            return;
        }
        setErrorCelular(null);
        // La pestaña se abre antes de esperar al servidor para que el navegador no la bloquee.
        const ventana = window.open('', '_blank');
        setEnviando(true);
        try {
            const { data } = await axios.post(`/ventas/${idVenta}/enviar`, { celular });
            if (ventana) ventana.location.href = data.whatsapp;
            else window.location.href = data.whatsapp;
            toast.success('WhatsApp abierto', `Pulsa Enviar en el chat con ${celular}.`);
        } catch (err) {
            ventana?.close();
            setErrorCelular(err.response?.data?.errors?.celular?.[0] || err.response?.data?.message || 'No se pudo preparar el envío.');
        } finally {
            setEnviando(false);
        }
    };

    const compartirArchivo = async () => {
        try {
            await navigator.share({ files: [archivo], title: preparado.archivo, text: `Comprobante ${preparado.numero}` });
        } catch (err) {
            if (err?.name !== 'AbortError') toast.error('No se pudo compartir', 'Usa "Enviar al número".');
        }
    };

    const copiarEnlace = async () => {
        try {
            await navigator.clipboard.writeText(preparado.enlace);
            setCopiado(true);
            setTimeout(() => setCopiado(false), 2000);
        } catch {
            toast.error('No se pudo copiar el enlace');
        }
    };

    return (
        <Dialog open={abierto} onClose={enviando ? () => {} : onCerrar} size="md" title="Enviar comprobante"
            description={preparado ? `${preparado.numero} · PDF listo` : 'Boleta o factura en PDF para el cliente.'}
            footer={<Button variant="secondary" onClick={onCerrar} disabled={enviando}>Cerrar</Button>}>
            <div className="space-y-5 p-5">
                {cargando && !preparado && (
                    <p className="flex items-center gap-2 text-sm text-slate-500"><Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />Generando el PDF…</p>
                )}
                {error && <p className="rounded-lg bg-rose-50 px-3 py-2.5 text-sm text-rose-800 ring-1 ring-rose-200" role="alert">{error}</p>}

                {preparado && (
                    <>
                        <div className="flex items-center gap-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-rose-100 text-rose-700"><FileText className="h-5 w-5" aria-hidden="true" /></span>
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium text-slate-900">{preparado.archivo}</p>
                                <p className="text-xs text-slate-500">El enlace funciona sin iniciar sesión y vence en {preparado.vence_en_dias} días.</p>
                            </div>
                            <a href={`/ventas/${idVenta}/archivo/pdf`} className={buttonClasses({ variant: 'ghost', size: 'sm' })} aria-label="Descargar PDF"><Download className="h-4 w-4" aria-hidden="true" /></a>
                        </div>

                        <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); enviarAlNumero(); }} noValidate>
                            <Field label="Celular del cliente (WhatsApp)" error={errorCelular} htmlFor="celular-whatsapp"
                                hint={preparado.celular_sugerido ? 'Tomado de la ficha del cliente.' : 'Se guardará en la ficha del cliente si no tiene uno.'}>
                                <div className="flex gap-2">
                                    <span className="grid h-10 place-items-center rounded-lg bg-slate-100 px-3 font-mono text-sm text-slate-600 ring-1 ring-slate-200">+51</span>
                                    <Input id="celular-whatsapp" className="h-10 font-mono text-base tracking-wider" inputMode="tel" autoComplete="tel" placeholder="9XXXXXXXX" autoFocus
                                        value={celular} aria-invalid={errorCelular ? true : undefined}
                                        onChange={(e) => { setCelular(e.target.value.replace(/\D/g, '').replace(/^51(?=9\d{8}$)/, '').slice(0, 9)); setErrorCelular(null); }} />
                                </div>
                            </Field>
                            <Button type="submit" block size="lg" icon={MessageCircle} loading={enviando} disabled={!celularValido(celular)}
                                className="!bg-none !bg-emerald-600 !text-white hover:!bg-emerald-700 disabled:!bg-slate-300">
                                Enviar al número por WhatsApp
                            </Button>
                        </form>

                        <div className="space-y-2 border-t border-slate-100 pt-4">
                            <p className="text-xs font-medium text-slate-700">Otras formas</p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <Button variant="secondary" icon={Share2} onClick={compartirArchivo} disabled={!puedeCompartirArchivo}
                                    title={puedeCompartirArchivo ? 'Envía el archivo PDF: eliges WhatsApp y el contacto' : 'Este equipo no permite compartir archivos'}>
                                    {archivo || !cargando ? 'Compartir archivo PDF' : 'Preparando archivo…'}
                                </Button>
                                <Button variant="secondary" icon={copiado ? Check : Copy} onClick={copiarEnlace}>{copiado ? 'Enlace copiado' : 'Copiar enlace'}</Button>
                            </div>
                            {!puedeCompartirArchivo && archivo && (
                                <p className="text-xs text-slate-500">Para enviar el archivo mismo, abre el sistema desde un celular o tablet: este equipo no permite compartir archivos.</p>
                            )}
                        </div>
                    </>
                )}
            </div>
        </Dialog>
    );
}
