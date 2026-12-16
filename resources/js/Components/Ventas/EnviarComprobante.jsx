import { useEffect, useState } from 'react';
import axios from 'axios';
import { Check, Copy, Download, FileText, Loader2, Share2 } from 'lucide-react';
import { Button, Dialog, buttonClasses, toast } from '@/Components/ui';
import MensajeWhatsApp from '@/Components/WhatsApp/MensajeWhatsApp';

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
    const [copiado, setCopiado] = useState(false);
    const idVenta = venta?.id_venta;

    useEffect(() => {
        if (!abierto || !idVenta) return undefined;
        let vigente = true;
        setPreparado(null); setArchivo(null); setError(null); setCopiado(false);
        setCargando(true);
        (async () => {
            try {
                const { data } = await axios.post(`/ventas/${idVenta}/enviar`);
                if (!vigente) return;
                setPreparado(data);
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

    // Guarda el celular en la ficha del cliente (si no tenía) antes de abrir WhatsApp.
    const guardarCelular = (celular) => axios.post(`/ventas/${idVenta}/enviar`, { celular });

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
        <Dialog open={abierto} onClose={onCerrar} size="md" title="Enviar comprobante"
            description={preparado ? `${preparado.numero} · PDF listo` : 'Boleta o factura en PDF para el cliente.'}
            footer={<Button variant="secondary" onClick={onCerrar}>Cerrar</Button>}>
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

                        <MensajeWhatsApp mensajeInicial={preparado.mensaje} celularInicial={preparado.celular_sugerido ?? ''} onAntesDeEnviar={guardarCelular}
                            hintCelular={preparado.celular_sugerido ? 'Tomado de la ficha del cliente. Si escribes otro, se actualiza la ficha.' : 'Se guardará en la ficha del cliente.'}
                            etiqueta="Enviar al número por WhatsApp" />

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
