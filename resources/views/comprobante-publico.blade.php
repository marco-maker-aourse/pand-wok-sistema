<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="{{ $color }}">
    <title>{{ $tipo }} {{ $numero }} · {{ $empresa }}</title>
    <style>
        :root { --marca: {{ $color }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; display: flex; flex-direction: column; }
        header { background: var(--marca); color: #fff; padding: 28px 20px 64px; text-align: center; }
        header img { height: 56px; width: 56px; object-fit: contain; border-radius: 14px; background: #fff; padding: 6px; }
        header h1 { margin: 10px 0 0; font-size: 18px; font-weight: 700; }
        main { flex: 1; width: 100%; max-width: 420px; margin: -44px auto 0; padding: 0 16px 24px; }
        .tarjeta { background: #fff; border-radius: 18px; box-shadow: 0 10px 30px -12px rgba(15, 23, 42, .25); padding: 22px 20px; }
        .tipo { margin: 0; font-size: 13px; color: #64748b; }
        .numero { margin: 2px 0 0; font-size: 20px; font-weight: 700; letter-spacing: .02em; font-variant-numeric: tabular-nums; }
        dl { display: grid; grid-template-columns: 1fr auto; gap: 8px 12px; margin: 18px 0 0; padding-top: 16px; border-top: 1px dashed #cbd5e1; font-size: 14px; }
        dt { color: #64748b; } dd { margin: 0; text-align: right; font-variant-numeric: tabular-nums; }
        .total { font-size: 22px; font-weight: 800; color: var(--marca); }
        .acciones { display: grid; gap: 10px; margin-top: 22px; }
        .boton { display: flex; align-items: center; justify-content: center; gap: 8px; min-height: 50px; border-radius: 14px; font-size: 16px; font-weight: 600; text-decoration: none; }
        .principal { background: var(--marca); color: #fff; }
        .secundario { background: #fff; color: #0f172a; border: 1px solid #cbd5e1; }
        .boton:focus-visible { outline: 3px solid #0f172a; outline-offset: 2px; }
        .boton svg { width: 20px; height: 20px; }
        .nota { margin: 16px 4px 0; font-size: 12px; line-height: 1.5; color: #64748b; text-align: center; }
    </style>
</head>
<body>
    <header>
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <h1>{{ $empresa }}</h1>
    </header>
    <main>
        <section class="tarjeta" aria-label="Comprobante">
            <p class="tipo">{{ $tipo }}</p>
            <p class="numero">{{ $numero }}</p>
            <dl>
                @if ($fecha)<dt>Fecha</dt><dd>{{ $fecha }}</dd>@endif
                <dt>Total</dt><dd class="total">S/ {{ $total }}</dd>
            </dl>
            <div class="acciones">
                <a class="boton principal" href="{{ $descargar }}" download="{{ $numero }}.pdf">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                    Descargar PDF
                </a>
                <a class="boton secundario" href="{{ $ver }}" target="_blank" rel="noopener">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                    Ver en el navegador
                </a>
            </div>
        </section>
        <p class="nota">Si la descarga no empieza, toca el menú de WhatsApp (los tres puntos) y elige «Abrir en el navegador». Este enlace estará disponible hasta el {{ $vence }}.</p>
    </main>
</body>
</html>
