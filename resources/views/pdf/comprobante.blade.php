<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    @php
        // Un solo color de acento (el de la marca, ya validado para leerse sobre blanco).
        $acento = $acento ?? '#1e293b';
    @endphp
    <style>
        @page { margin: 40px 44px 36px; }
        * { box-sizing: border-box; }
        body { color: #1e293b; font-family: DejaVu Sans, sans-serif; font-size: 8.5px; line-height: 1.45; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        p { margin: 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .center { text-align: center; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .etq { color: #64748b; font-size: 7px; letter-spacing: .3px; }

        /* Cabecera: marca a la izquierda, datos fiscales a la derecha. */
        .head td { vertical-align: top; }
        .logo { width: 1%; padding-right: 14px; }
        .logo img { max-height: 64px; max-width: 120px; }
        .marca h1 { font-size: 14px; font-weight: bold; margin: 0 0 2px; color: #0f172a; }
        .marca p { color: #475569; font-size: 8px; }
        .fiscal { width: 190px; border: 1px solid {{ $acento }}; border-radius: 6px; padding: 9px 10px; text-align: center; }
        .fiscal .ruc { font-size: 9px; color: #475569; }
        .fiscal .titulo { color: {{ $acento }}; font-size: 10px; font-weight: bold; margin: 4px 0 3px; }
        .fiscal .numero { font-size: 12px; font-weight: bold; color: #0f172a; }

        .regla { border-top: 1px solid #e2e8f0; margin: 18px 0 14px; height: 0; }

        /* Cliente y emisión en dos columnas, sin cajas. */
        .datos td { vertical-align: top; width: 50%; }
        .dato { margin-bottom: 7px; }
        .dato .v { font-size: 9px; color: #0f172a; }

        /* Detalle: solo líneas horizontales finas. */
        .items { margin-top: 6px; }
        .items th { border-bottom: 1.2px solid {{ $acento }}; color: {{ $acento }}; font-size: 7px; font-weight: bold; padding: 0 4px 6px; text-align: left; letter-spacing: .3px; }
        .items th.right { text-align: right; }
        .items td { border-bottom: 1px solid #eef2f6; padding: 7px 4px; vertical-align: top; font-size: 8.5px; }
        .items .num { color: #94a3b8; }

        /* Totales apilados a la derecha. */
        .totales { margin-top: 12px; }
        .totales td { padding: 2px 4px; }
        .resumen { width: 220px; }
        .resumen td { padding: 3px 4px; }
        .resumen .total td { border-top: 1.2px solid {{ $acento }}; padding-top: 7px; font-size: 12px; font-weight: bold; color: #0f172a; }
        .resumen .total .moneda { color: {{ $acento }}; }
        .letras { color: #475569; font-size: 8px; padding-right: 20px; vertical-align: bottom; }

        .pago { margin-top: 16px; color: #475569; }

        .pie { margin-top: 26px; border-top: 1px solid #e2e8f0; padding-top: 12px; }
        .pie td { vertical-align: middle; }
        .qr { width: 84px; }
        .leyenda { color: #64748b; font-size: 7.5px; }
        .gracias { color: {{ $acento }}; font-size: 9px; font-weight: bold; text-align: right; }
    </style>
</head>
<body>
@php
    $e = $comprobante['emisor'];
    $d = $comprobante['documento'];
    $c = $comprobante['cliente'];
    $t = $comprobante['totales'];
    $p = $comprobante['pedido'] ?? null;
    $local = $e['establecimiento'] ?? [];
    $mostrarLocal = filled($local['direccion'] ?? null) && filled($e['direccion'] ?? null) && mb_strtoupper((string) ($local['direccion'] ?? '')) !== mb_strtoupper((string) ($e['direccion'] ?? ''));
    $identificado = $c['identificado'] ?? true;
    $esFactura = ($d['codigo_sunat'] ?? null) === '01';
    $numero = filled($d['serie'] ?? null) ? $d['serie'].'-'.$d['correlativo'] : $d['numero'];
    $monto = fn ($valor) => number_format((float) $valor, 2);
    $cantidad = fn ($valor) => rtrim(rtrim(number_format((float) $valor, 3, '.', ','), '0'), '.');
    $conCodigo = collect($comprobante['items'])->contains(fn ($item) => filled($item['codigo'] ?? null));
    $nombreComercial = $e['nombre_comercial'] ?: ($e['razon_social'] ?: config('app.name'));
    $igv = isset($t['igv_porcentaje']) ? rtrim(rtrim(number_format((float) $t['igv_porcentaje'], 2), '0'), '.').'%' : '';
@endphp

<table class="head"><tr>
    @if(filled($logo ?? null))<td class="logo"><img src="{{ $logo }}" alt="Logo"></td>@endif
    <td class="marca">
        <h1>{{ $nombreComercial }}</h1>
        @if($e['razon_social'] && mb_strtoupper($e['razon_social']) !== mb_strtoupper($nombreComercial))<p>{{ $e['razon_social'] }}</p>@endif
        <p>{{ $e['direccion'] ?: ($local['direccion'] ?? '') }}</p>
        @if($mostrarLocal)<p>{{ $local['nombre'] ?? 'Establecimiento' }}: {{ $local['direccion'] }}</p>@endif
        @if(filled($local['telefono'] ?? null))<p>Tel. {{ $local['telefono'] }}</p>@endif
    </td>
    <td class="fiscal">
        <p class="ruc">RUC {{ $e['ruc'] ?: '—' }}</p>
        <p class="titulo">{{ $d['titulo'] }}</p>
        <p class="numero">{{ $numero }}</p>
    </td>
</tr></table>

<div class="regla"></div>

<table class="datos"><tr>
    <td>
        <div class="dato"><p class="etq">{{ $esFactura ? 'Razón social' : 'Cliente' }}</p><p class="v">{{ $identificado ? $c['nombre'] : 'Clientes varios' }}</p></div>
        @if($identificado)<div class="dato"><p class="etq">{{ $c['tipo_documento_corto'] ?? $c['tipo_documento'] }}</p><p class="v mono">{{ $c['numero_documento'] }}</p></div>@endif
        @if($identificado && filled($c['direccion']))<div class="dato"><p class="etq">Dirección</p><p class="v">{{ $c['direccion'] }}</p></div>@endif
    </td>
    <td>
        <table><tr>
            <td style="width:50%"><div class="dato"><p class="etq">Fecha de emisión</p><p class="v">{{ $d['fecha'] ?? '—' }} {{ $d['hora'] ?? '' }}</p></div></td>
            <td><div class="dato"><p class="etq">Moneda · Pago</p><p class="v">{{ ucfirst(mb_strtolower($d['moneda'] ?? 'Soles')) }} · {{ ucfirst(mb_strtolower($d['forma_pago'] ?? 'Contado')) }}</p></div></td>
        </tr><tr>
            @if($p)<td><div class="dato"><p class="etq">Pedido</p><p class="v">{{ $p['tipo'] }}@if(filled($p['mesa'])) {{ $p['mesa'] }}@endif · N° {{ $p['numero'] }}</p></div></td>@endif
            @if(filled($comprobante['operacion']['cajero'] ?? null) || filled($p['mozo'] ?? null))
            <td><div class="dato"><p class="etq">Atendido por</p><p class="v">{{ collect([$p['mozo'] ?? null, $comprobante['operacion']['cajero'] ?? null])->filter()->unique()->implode(' · ') }}</p></div></td>
            @endif
        </tr></table>
    </td>
</tr></table>

<table class="items">
    <thead><tr>
        <th style="width:18px">#</th>
        @if($conCodigo)<th style="width:58px">CÓDIGO</th>@endif
        <th>DESCRIPCIÓN</th>
        <th class="right" style="width:40px">CANT.</th>
        <th style="width:54px">UNIDAD</th>
        <th class="right" style="width:62px">P. UNIT.</th>
        <th class="right" style="width:66px">IMPORTE</th>
    </tr></thead>
    <tbody>
    @foreach($comprobante['items'] as $i => $detalle)
        <tr>
            <td class="num">{{ $i + 1 }}</td>
            @if($conCodigo)<td class="mono muted">{{ $detalle['codigo'] ?: '—' }}</td>@endif
            <td>{{ $detalle['nombre'] }}</td>
            <td class="right">{{ $cantidad($detalle['cantidad']) }}</td>
            <td class="muted">{{ ucfirst(mb_strtolower($detalle['unidad'] ?? $detalle['presentacion'])) }}</td>
            <td class="right">{{ $monto($detalle['precio_unitario']) }}</td>
            <td class="right">{{ $monto($detalle['subtotal']) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="totales"><tr>
    <td class="letras">@if(filled($t['total_letras'] ?? null))<span class="etq">Son</span><br>{{ $t['total_letras'] }}@endif</td>
    <td class="resumen">
        <table>
            @if((float) $t['descuento'] > 0)<tr><td class="muted">Descuento</td><td class="right">-{{ $monto($t['descuento']) }}</td></tr>@endif
            <tr><td class="muted">Op. gravada</td><td class="right">{{ $monto($t['gravadas']) }}</td></tr>
            @if((float) $t['exoneradas'] > 0)<tr><td class="muted">Op. exonerada</td><td class="right">{{ $monto($t['exoneradas']) }}</td></tr>@endif
            <tr><td class="muted">IGV {{ $igv }}</td><td class="right">{{ $monto($t['igv']) }}</td></tr>
            <tr class="total"><td>Total <span class="moneda">S/</span></td><td class="right">{{ $monto($t['total']) }}</td></tr>
        </table>
    </td>
</tr></table>

@if(count($comprobante['pagos']))
<p class="pago">
    @foreach($comprobante['pagos'] as $pago)
        Pagado con {{ mb_strtolower($pago['metodo']) }}: S/ {{ $monto($pago['monto']) }}@if($pago['monto_recibido']) · recibido S/ {{ $monto($pago['monto_recibido']) }}@endif @if($pago['vuelto']) · vuelto S/ {{ $monto($pago['vuelto']) }}@endif @if($pago['referencia']) · operación {{ $pago['referencia'] }}@endif<br>
    @endforeach
</p>
@endif

<table class="pie"><tr>
    @if(filled($qr ?? null))<td class="qr"><img src="{{ $qr }}" alt="Código QR del comprobante" width="76" height="76"></td>@endif
    <td class="leyenda">
        {{ $comprobante['leyendas']['representacion'] ?? 'Representación impresa del comprobante electrónico' }}<br>
        {{ $comprobante['leyendas']['consulta'] ?? '' }}
        @if(filled($comprobante['hash_cpe'] ?? null))<br>Resumen: <span class="mono">{{ $comprobante['hash_cpe'] }}</span>@endif
    </td>
    <td class="gracias">{{ $e['pie_ticket'] ?: '¡Gracias por su preferencia!' }}</td>
</tr></table>
</body>
</html>
