<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        /* Formato clásico de representación impresa (A4): cabecera con recuadro de RUC,
           recuadro del cliente, detalle con columnas hasta el pie, QR y totales. */
        @page { margin: 28px 30px 46px; }
        * { box-sizing: border-box; }
        body { color: #111111; font-family: DejaVu Sans, sans-serif; font-size: 7.6px; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        p { margin: 0; line-height: 1.45; }
        .b { font-weight: bold; }
        .right { text-align: right; }
        .center { text-align: center; }
        .caja { border: 1px solid #333333; border-radius: 7px; }

        /* Cabecera. */
        .head td { vertical-align: middle; }
        .logo { width: 170px; }
        .logo img { max-height: 70px; max-width: 160px; }
        .emisor { text-align: center; padding: 0 8px; }
        .emisor .nombre { font-size: 13px; font-weight: bold; }
        .emisor .razon { font-size: 8px; font-weight: bold; }
        .fiscal { width: 205px; }
        .fiscal .caja { padding: 11px 8px; text-align: center; }
        .fiscal .ruc { font-size: 10px; font-weight: bold; }
        .fiscal .titulo { font-size: 12.5px; font-weight: bold; margin: 9px 0; line-height: 1.25; }
        .fiscal .numero { font-size: 11px; font-weight: bold; }

        /* Cliente. */
        .cliente { margin-top: 9px; padding: 5px 8px; }
        .cliente td { padding: 1px 0; vertical-align: top; }
        .cliente .k { font-weight: bold; width: 88px; }
        .obs { margin: 5px 0 4px; }

        /* Datos de emisión + detalle en un mismo recuadro. */
        .detalle { overflow: hidden; }
        .emision th, .emision td { border-right: 1px solid #333333; padding: 4px 5px 1px; text-align: center; vertical-align: top; }
        .emision td { padding: 0 5px 4px; }
        .emision th:last-child, .emision td:last-child { border-right: 0; }
        .emision th { font-size: 7px; }
        .items th { border-top: 1px solid #333333; border-bottom: 1px solid #333333; border-right: 1px solid #333333; font-size: 7px; padding: 6px 4px; text-align: center; }
        .items td { border-right: 1px solid #333333; padding: 4px 5px; vertical-align: top; }
        .items th:last-child, .items td:last-child { border-right: 0; }

        .son { font-weight: bold; margin-top: 5px; }
        .final { margin-top: 8px; }
        .final td { vertical-align: top; }
        .qr { width: 110px; }
        .totales { width: 260px; }
        .totales td { padding: 1.5px 4px; }
        .totales .k { font-weight: bold; text-align: right; }
        .totales .v { text-align: right; width: 80px; }
        .totales .total td { font-size: 9.5px; }
        .totales .total .v { border-top: 1px solid #111111; font-size: 11px; }
        .pago { color: #333333; margin-top: 6px; }
        .gracias { font-weight: bold; margin-top: 10px; }

        .pie { position: fixed; bottom: -30px; left: 0; right: 0; border-top: 1px solid #333333; padding-top: 4px; text-align: center; font-size: 6.8px; color: #333333; }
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
    $numero = filled($d['serie'] ?? null) ? $d['serie'].' - '.$d['correlativo'] : $d['numero'];
    $monto = fn ($valor) => number_format((float) $valor, 2);
    $cantidad = fn ($valor) => rtrim(rtrim(number_format((float) $valor, 3, '.', ','), '0'), '.');
    $conCodigo = collect($comprobante['items'])->contains(fn ($item) => filled($item['codigo'] ?? null));
    $nombreComercial = $e['nombre_comercial'] ?: ($e['razon_social'] ?: config('app.name'));
    $columnas = $conCodigo ? 6 : 5;
    // Las columnas del detalle se prolongan hasta cerca del pie, como en el formato impreso.
    $alturaRelleno = max(20, 590 - count($comprobante['items']) * 23);
    $observaciones = collect([
        $p ? trim(($p['tipo'] ?? 'Pedido').' '.($p['mesa'] ?? '')) : null,
        $p ? 'Pedido N° '.$p['numero'] : null,
        filled($p['mozo'] ?? null) ? 'Atendió: '.$p['mozo'] : null,
    ])->filter()->implode(' · ');
@endphp

<table class="head"><tr>
    <td class="logo">@if(filled($logo ?? null))<img src="{{ $logo }}" alt="Logo">@endif</td>
    <td class="emisor">
        <p class="nombre">{{ mb_strtoupper($nombreComercial) }}</p>
        @if($e['razon_social'] && mb_strtoupper($e['razon_social']) !== mb_strtoupper($nombreComercial))<p class="razon">{{ $e['razon_social'] }}</p>@endif
        <p>{{ $e['direccion'] ?: ($local['direccion'] ?? '') }}</p>
        @if($mostrarLocal)<p>{{ $local['nombre'] ?? 'Establecimiento' }}: {{ $local['direccion'] }}</p>@endif
        @if(filled($local['telefono'] ?? null))<p><span class="b">Telf:</span> {{ $local['telefono'] }}</p>@endif
    </td>
    <td class="fiscal">
        <div class="caja">
            <p class="ruc">R.U.C. {{ $e['ruc'] ?: '—' }}</p>
            <p class="titulo">{{ $d['titulo'] }}</p>
            <p class="numero">N° {{ $numero }}</p>
        </div>
    </td>
</tr></table>

<div class="caja cliente">
    <table>
        <tr><td class="k">{{ $esFactura ? 'Razón social' : 'Cliente' }}</td><td>: {{ $identificado ? $c['nombre'] : 'CLIENTES VARIOS' }}</td></tr>
        <tr><td class="k">Dirección</td><td>: {{ $identificado && filled($c['direccion']) ? $c['direccion'] : '---' }}</td></tr>
        <tr><td class="k">{{ $identificado ? ($c['tipo_documento_corto'] ?? $c['tipo_documento']) : 'Documento' }}</td><td>: {{ $identificado ? $c['numero_documento'] : '---' }}</td></tr>
    </table>
</div>

<p class="obs"><span class="b">Observaciones</span>@if($observaciones) &nbsp; {{ $observaciones }}@endif</p>

<div class="caja detalle">
    <table class="emision">
        <tr>
            <th style="width:110px">FECHA EMISIÓN</th>
            <th style="width:80px">MONEDA</th>
            <th>CAJERO</th>
            <th style="width:110px">CAJA</th>
            <th style="width:120px">COND. DE PAGO</th>
        </tr>
        <tr>
            <td>{{ $d['fecha'] ?? '—' }} {{ $d['hora'] ?? '' }}</td>
            <td>{{ $d['moneda'] ?? 'SOLES' }}</td>
            <td>{{ $comprobante['operacion']['cajero'] ?? '—' }}</td>
            <td>{{ $comprobante['operacion']['caja'] ?? '—' }}</td>
            <td>{{ $d['forma_pago'] ?? 'CONTADO' }}</td>
        </tr>
    </table>
    <table class="items">
        <thead><tr>
            <th style="width:56px">CANTIDAD</th>
            <th style="width:58px">U.M</th>
            @if($conCodigo)<th style="width:62px">CÓDIGO</th>@endif
            <th>DESCRIPCIÓN</th>
            <th style="width:74px">PRECIO UNIT.</th>
            <th style="width:80px">IMPORTE (Inc. IGV)</th>
        </tr></thead>
        <tbody>
        @foreach($comprobante['items'] as $detalle)
            <tr>
                <td class="right">{{ $cantidad($detalle['cantidad']) }}</td>
                <td class="center">{{ mb_strtoupper($detalle['unidad'] ?? $detalle['presentacion']) }}</td>
                @if($conCodigo)<td>{{ $detalle['codigo'] ?: '' }}</td>@endif
                <td>{{ mb_strtoupper($detalle['nombre']) }}</td>
                <td class="right">{{ $monto($detalle['precio_unitario']) }}</td>
                <td class="right">{{ $monto($detalle['subtotal']) }}</td>
            </tr>
        @endforeach
            <tr>@for($j = 0; $j < $columnas; $j++)<td style="height: {{ $alturaRelleno }}px"></td>@endfor</tr>
        </tbody>
    </table>
</div>

@if(filled($t['total_letras'] ?? null))<p class="son">SON: {{ mb_strtoupper($t['total_letras']) }}</p>@endif

<table class="final"><tr>
    <td class="qr">@if(filled($qr ?? null))<img src="{{ $qr }}" alt="Código QR del comprobante" width="92" height="92">@endif</td>
    <td>
        @if(count($comprobante['pagos']))
            <div class="pago">
            @foreach($comprobante['pagos'] as $pago)
                <p><span class="b">{{ $pago['metodo'] }}:</span> S/ {{ $monto($pago['monto']) }}@if($pago['monto_recibido']) · Recibido S/ {{ $monto($pago['monto_recibido']) }}@endif @if($pago['vuelto']) · Vuelto S/ {{ $monto($pago['vuelto']) }}@endif @if($pago['referencia']) · Op. {{ $pago['referencia'] }}@endif</p>
            @endforeach
            </div>
        @endif
        @if(filled($comprobante['hash_cpe'] ?? null))<p class="pago">Resumen: {{ $comprobante['hash_cpe'] }}</p>@endif
        <p class="gracias">{{ $e['pie_ticket'] ?: '¡Gracias por su preferencia!' }}</p>
    </td>
    <td class="totales">
        <table>
            @if((float) $t['descuento'] > 0)<tr><td class="k">DESCUENTO (S/)</td><td class="v">{{ $monto($t['descuento']) }}</td></tr>@endif
            <tr><td class="k">OP. GRAVADA (S/)</td><td class="v">{{ $monto($t['gravadas']) }}</td></tr>
            @if((float) $t['exoneradas'] > 0)<tr><td class="k">OP. EXONERADA (S/)</td><td class="v">{{ $monto($t['exoneradas']) }}</td></tr>@endif
            <tr><td class="k">TOTAL IGV (S/)</td><td class="v">{{ $monto($t['igv']) }}</td></tr>
            <tr class="total"><td class="k">IMPORTE TOTAL (S/)</td><td class="v b">{{ $monto($t['total']) }}</td></tr>
        </table>
    </td>
</tr></table>

<div class="pie">
    {{ $comprobante['leyendas']['representacion'] ?? 'Representación impresa del comprobante electrónico' }}. {{ $comprobante['leyendas']['consulta'] ?? '' }}
</div>
</body>
</html>
