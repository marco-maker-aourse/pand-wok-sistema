<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 26px 30px 28px; }
        * { box-sizing: border-box; }
        body { color: #0f172a; font-family: DejaVu Sans, sans-serif; font-size: 8.5px; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        p { line-height: 1.5; margin: 1px 0; }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .center { text-align: center; }
        .mono { font-family: DejaVu Sans Mono, monospace; }

        /* Cabecera: logo, emisor y recuadro fiscal (RUC, tipo y número). */
        .head td { vertical-align: middle; }
        .logo { width: 92px; padding-right: 12px; }
        .logo img { max-height: 72px; max-width: 88px; }
        .issuer { padding-right: 14px; }
        .issuer h1 { font-size: 13px; margin: 0 0 3px; text-transform: uppercase; }
        .issuer .razon { font-size: 9px; font-weight: bold; }
        .fiscal { border: 1.6px solid #0f172a; text-align: center; width: 200px; padding: 0; }
        .fiscal .ruc { font-size: 12px; font-weight: bold; padding: 9px 6px 5px; }
        .fiscal .titulo { background: #0f172a; color: #ffffff; font-size: 10.5px; font-weight: bold; letter-spacing: .4px; padding: 6px; }
        .fiscal .numero { font-size: 12.5px; font-weight: bold; padding: 6px 6px 9px; }

        /* Datos del cliente y de la emisión. */
        .datos { border: 1px solid #94a3b8; margin-top: 12px; }
        .datos td { padding: 3px 8px; vertical-align: top; }
        .datos tr:first-child td { padding-top: 7px; }
        .datos tr:last-child td { padding-bottom: 7px; }
        .k { color: #334155; font-weight: bold; text-transform: uppercase; white-space: nowrap; width: 1%; }
        .sep { width: 10px; }

        /* Detalle con columnas enmarcadas, como la representación impresa clásica. */
        .items { margin-top: 10px; }
        .items th { background: #0f172a; color: #ffffff; font-size: 7.5px; letter-spacing: .3px; padding: 6px 5px; text-transform: uppercase; border: 1px solid #0f172a; }
        .items td { border-left: 1px solid #cbd5e1; border-right: 1px solid #cbd5e1; padding: 5px; vertical-align: top; }
        .items tbody tr:nth-child(even) td { background: #f8fafc; }
        .items tbody tr:last-child td { border-bottom: 1px solid #cbd5e1; }
        .items .relleno td { height: 18px; }
        .opciones { color: #64748b; font-size: 7.5px; }

        /* Franja de totales. */
        .franja { margin-top: 8px; }
        .franja th { background: #e2e8f0; border: 1px solid #94a3b8; color: #0f172a; font-size: 7px; padding: 4px; text-transform: uppercase; }
        .franja td { border: 1px solid #94a3b8; font-size: 9px; padding: 5px; text-align: right; }
        .franja .total { background: #0f172a; color: #ffffff; font-size: 11px; font-weight: bold; }
        .letras { font-size: 8.5px; margin-top: 6px; }

        .caja { border: 1px solid #94a3b8; margin-top: 10px; padding: 7px 9px; }
        .etiqueta { color: #334155; font-size: 7.5px; font-weight: bold; text-transform: uppercase; }

        .pie { margin-top: 14px; }
        .pie td { vertical-align: middle; }
        .qr { width: 104px; }
        .leyenda { color: #334155; font-size: 8px; text-align: right; }
        .gracias { border-top: 1px solid #cbd5e1; color: #0f172a; font-size: 9px; font-weight: bold; margin-top: 12px; padding-top: 8px; text-align: center; }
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
    // El local solo se agrega si existe domicilio fiscal y es otra dirección.
    $mostrarLocal = filled($local['direccion'] ?? null) && filled($e['direccion'] ?? null) && mb_strtoupper((string) ($local['direccion'] ?? '')) !== mb_strtoupper((string) ($e['direccion'] ?? ''));
    $identificado = $c['identificado'] ?? true;
    $esFactura = ($d['codigo_sunat'] ?? null) === '01';
    $numero = filled($d['serie'] ?? null) ? $d['serie'].' - '.$d['correlativo'] : $d['numero'];
    $monto = fn ($valor) => number_format((float) $valor, 2);
    $cantidad = fn ($valor) => rtrim(rtrim(number_format((float) $valor, 3, '.', ','), '0'), '.');
    $conCodigo = collect($comprobante['items'])->contains(fn ($item) => filled($item['codigo'] ?? null));
    $columnas = $conCodigo ? 7 : 6;
    // Unas filas vacías mantienen el cuerpo del detalle con aspecto de formulario en ventas cortas.
    $relleno = max(0, 6 - count($comprobante['items']));
@endphp

<table class="head"><tr>
    @if(filled($logo ?? null))<td class="logo"><img src="{{ $logo }}" alt="Logo"></td>@endif
    <td class="issuer">
        <h1>{{ $e['nombre_comercial'] ?: ($e['razon_social'] ?: config('app.name')) }}</h1>
        @if($e['nombre_comercial'] && $e['razon_social'] && mb_strtoupper($e['nombre_comercial']) !== mb_strtoupper($e['razon_social']))<p class="razon">{{ $e['razon_social'] }}</p>@endif
        <p><strong>Domicilio fiscal:</strong> {{ $e['direccion'] ?: ($local['direccion'] ?? 'No configurado') }}</p>
        @if($mostrarLocal)<p><strong>{{ $local['nombre'] ?? 'Establecimiento' }}:</strong> {{ $local['direccion'] }}</p>@endif
        @if(filled($local['telefono'] ?? null))<p><strong>Teléfono:</strong> {{ $local['telefono'] }}</p>@endif
    </td>
    <td class="fiscal">
        <div class="ruc">R.U.C. N° {{ $e['ruc'] ?: '—' }}</div>
        <div class="titulo">{{ $d['titulo'] }}</div>
        <div class="numero">N° {{ $numero }}</div>
    </td>
</tr></table>

<table class="datos">
    <tr>
        <td class="k">{{ $esFactura ? 'Razón social' : 'Señor(es)' }}</td><td>: {{ $identificado ? $c['nombre'] : 'CLIENTES VARIOS' }}</td>
        <td class="sep"></td>
        <td class="k">Fecha emisión</td><td>: {{ $d['fecha'] ?? '—' }} {{ $d['hora'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="k">{{ $identificado ? ($c['tipo_documento_corto'] ?? $c['tipo_documento']) : 'Documento' }}</td><td class="mono">: {{ $identificado ? $c['numero_documento'] : '—' }}</td>
        <td class="sep"></td>
        <td class="k">Moneda</td><td>: {{ $d['moneda'] ?? 'SOLES' }}</td>
    </tr>
    <tr>
        <td class="k">Dirección</td><td>: {{ $identificado && filled($c['direccion']) ? $c['direccion'] : '—' }}</td>
        <td class="sep"></td>
        <td class="k">Forma de pago</td><td>: {{ $d['forma_pago'] ?? 'CONTADO' }}</td>
    </tr>
    @if($p || filled($comprobante['operacion']['cajero'] ?? null))
    <tr>
        <td class="k">Pedido</td><td>: @if($p){{ $p['tipo'] }}@if(filled($p['mesa'])) {{ $p['mesa'] }}@endif · N° {{ $p['numero'] }}@if(filled($p['mozo'])) · Atendió: {{ $p['mozo'] }}@endif @else — @endif</td>
        <td class="sep"></td>
        <td class="k">Cajero</td><td>: {{ $comprobante['operacion']['cajero'] ?? '—' }}@if(filled($comprobante['operacion']['caja'] ?? null)) · {{ $comprobante['operacion']['caja'] }}@endif</td>
    </tr>
    @endif
</table>

<table class="items">
    <thead><tr>
        <th class="center" style="width:22px">N°</th>
        @if($conCodigo)<th style="width:62px">Código</th>@endif
        <th class="right" style="width:44px">Cant.</th>
        <th class="center" style="width:58px">Unidad</th>
        <th>Descripción</th>
        <th class="right" style="width:66px">P. unitario</th>
        <th class="right" style="width:70px">Importe</th>
    </tr></thead>
    <tbody>
    @foreach($comprobante['items'] as $i => $detalle)
        <tr>
            <td class="center">{{ $i + 1 }}</td>
            @if($conCodigo)<td class="mono">{{ $detalle['codigo'] ?: '—' }}</td>@endif
            <td class="right">{{ $cantidad($detalle['cantidad']) }}</td>
            <td class="center">{{ mb_strtoupper($detalle['unidad'] ?? $detalle['presentacion']) }}</td>
            <td>{{ $detalle['nombre'] }}</td>
            <td class="right">{{ $monto($detalle['precio_unitario']) }}</td>
            <td class="right">{{ $monto($detalle['subtotal']) }}</td>
        </tr>
    @endforeach
    @for($i = 0; $i < $relleno; $i++)
        <tr class="relleno">@for($j = 0; $j < $columnas; $j++)<td></td>@endfor</tr>
    @endfor
    </tbody>
</table>

<table class="franja">
    <tr>
        <th>Descuento</th><th>Op. gravada</th><th>Op. exonerada</th>
        <th>I.G.V.{{ isset($t['igv_porcentaje']) ? ' '.rtrim(rtrim(number_format((float) $t['igv_porcentaje'], 2), '0'), '.').'%' : '' }}</th>
        <th>Importe total S/</th>
    </tr>
    <tr>
        <td>{{ $monto($t['descuento']) }}</td><td>{{ $monto($t['gravadas']) }}</td><td>{{ $monto($t['exoneradas']) }}</td>
        <td>{{ $monto($t['igv']) }}</td><td class="total">{{ $monto($t['total']) }}</td>
    </tr>
</table>
@if(filled($t['total_letras'] ?? null))<p class="letras"><strong>SON:</strong> {{ $t['total_letras'] }}</p>@endif

@if(count($comprobante['pagos']))
<div class="caja">
    <span class="etiqueta">Pago</span><br>
    @foreach($comprobante['pagos'] as $pago)
        <strong>{{ $pago['metodo'] }}:</strong> S/ {{ $monto($pago['monto']) }}@if($pago['monto_recibido']) · Recibido: S/ {{ $monto($pago['monto_recibido']) }}@endif @if($pago['vuelto']) · Vuelto: S/ {{ $monto($pago['vuelto']) }}@endif @if($pago['referencia']) · N° operación: {{ $pago['referencia'] }}@endif<br>
    @endforeach
</div>
@endif

<table class="pie"><tr>
    @if(filled($qr ?? null))<td class="qr"><img src="{{ $qr }}" alt="Código QR del comprobante" width="96" height="96"></td>@endif
    <td class="leyenda">
        <strong>{{ $comprobante['leyendas']['representacion'] ?? 'Representación impresa del comprobante electrónico' }}</strong><br>
        {{ $comprobante['leyendas']['consulta'] ?? '' }}<br>
        @if(filled($comprobante['hash_cpe'] ?? null))<span class="muted">Resumen (hash): <span class="mono">{{ $comprobante['hash_cpe'] }}</span></span>@endif
    </td>
</tr></table>

<p class="gracias">{{ $e['pie_ticket'] ?: '¡Gracias por su preferencia!' }}</p>
</body>
</html>
