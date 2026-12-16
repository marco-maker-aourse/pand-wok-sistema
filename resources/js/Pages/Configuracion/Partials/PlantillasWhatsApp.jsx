import { useRef } from 'react';
import { RotateCcw } from 'lucide-react';
import { Card, CardBody, CardHeader, Field, Textarea } from '@/Components/ui';

/** Valores de ejemplo para la vista previa. */
const EJEMPLO = {
    cliente: 'Marco', empresa: 'Chifa Pand Wok', tipo: 'boleta electrónica', numero: 'B001-00000123',
    total: '45.90', enlace: 'https://tu-dominio.pe/c/123…', dias: '30', puntos: '135',
};

const armar = (plantilla, valores) => {
    let texto = valores.cliente ? plantilla : plantilla.replace(/\s*\{cliente\}/g, '');
    Object.entries(valores).forEach(([clave, valor]) => { texto = texto.replaceAll(`{${clave}}`, valor); });
    return texto.trim();
};

function Plantilla({ titulo, descripcion, campo, valor, porDefecto, variables, onCambiar, error }) {
    const area = useRef(null);
    const texto = valor || porDefecto;

    // Inserta la variable donde está el cursor.
    const insertar = (clave) => {
        const el = area.current;
        const base = valor || porDefecto;
        const inicio = el?.selectionStart ?? base.length;
        const fin = el?.selectionEnd ?? base.length;
        const nuevo = `${base.slice(0, inicio)}{${clave}}${base.slice(fin)}`;
        onCambiar(nuevo);
        requestAnimationFrame(() => { el?.focus(); el?.setSelectionRange(inicio + clave.length + 2, inicio + clave.length + 2); });
    };

    return (
        <div className="space-y-2">
            <div className="flex items-start justify-between gap-2">
                <div>
                    <p className="text-sm font-medium text-slate-900">{titulo}</p>
                    <p className="text-xs text-slate-500">{descripcion}</p>
                </div>
                {valor && valor !== porDefecto && (
                    <button type="button" onClick={() => onCambiar('')} className="inline-flex shrink-0 items-center gap-1 text-xs font-medium text-slate-500 hover:text-slate-800">
                        <RotateCcw className="h-3 w-3" aria-hidden="true" />Texto por defecto
                    </button>
                )}
            </div>
            <Field label="Mensaje" error={error}>
                <Textarea ref={area} id={`plantilla-${campo}`} rows={5} maxLength={1000} value={texto} onChange={(e) => onCambiar(e.target.value === porDefecto ? '' : e.target.value)} className="text-sm" />
            </Field>
            <div className="flex flex-wrap gap-1.5" aria-label="Variables disponibles">
                {Object.entries(variables).map(([clave, explicacion]) => (
                    <button key={clave} type="button" title={explicacion} onClick={() => insertar(clave)}
                        className="rounded-md bg-slate-100 px-2 py-1 font-mono text-[11px] text-slate-700 ring-1 ring-slate-200 hover:bg-slate-200">{`{${clave}}`}</button>
                ))}
            </div>
            <div className="rounded-xl bg-[#e7ddd3] p-3" aria-label="Vista previa del mensaje">
                <p className="ml-auto max-w-[92%] whitespace-pre-wrap rounded-lg rounded-tr-none bg-[#d9fdd3] px-3 py-2 text-[13px] leading-snug text-slate-800 shadow-sm">{armar(texto, EJEMPLO)}</p>
            </div>
        </div>
    );
}

/** Plantillas de WhatsApp: vacías = texto por defecto del sistema. */
export default function PlantillasWhatsApp({ data, setData, errors, plantillas }) {
    if (!plantillas) return null;

    return (
        <Card>
            <CardHeader title="Mensajes de WhatsApp" description="Texto que se propone al enviar comprobantes e invitar al club de puntos. Se puede ajustar en cada envío." />
            <CardBody className="space-y-6">
                <Plantilla titulo="Envío de comprobante" descripcion="Boleta o factura en PDF." campo="mensaje_whatsapp_comprobante"
                    valor={data.mensaje_whatsapp_comprobante} porDefecto={plantillas.por_defecto.comprobante} variables={plantillas.variables.comprobante}
                    onCambiar={(v) => setData('mensaje_whatsapp_comprobante', v)} error={errors.mensaje_whatsapp_comprobante} />
                <Plantilla titulo="Invitación al club de puntos" descripcion="Saldo del cliente y enlace a la página de premios." campo="mensaje_whatsapp_puntos"
                    valor={data.mensaje_whatsapp_puntos} porDefecto={plantillas.por_defecto.puntos} variables={plantillas.variables.puntos}
                    onCambiar={(v) => setData('mensaje_whatsapp_puntos', v)} error={errors.mensaje_whatsapp_puntos} />
            </CardBody>
        </Card>
    );
}
