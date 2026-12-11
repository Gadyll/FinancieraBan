<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Ticket {{ $ticket['ticket_number'] ?? '' }} — MYBANK</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

/* ═══════════════════════════════════════════
   PANTALLA — vista previa adaptable (Móvil & Escritorio)
═══════════════════════════════════════════ */
@media screen {
    html, body {
        max-width: 100%;
        overflow-x: clip;
    }
    body {
        background: radial-gradient(circle at 50% 0%, #163052 0%, #0d1b2e 70%);
        min-height: 100vh;
        min-height: 100dvh;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1.15rem;
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        padding: 1.5rem 1rem calc(1.75rem + env(safe-area-inset-bottom, 0px));
    }

    .page-title {
        color: rgba(255,255,255,.72);
        font-size: .78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .14em;
        text-align: center;
    }

    /* Contenedor del ticket en pantalla: cómodo de leer en móvil y escritorio */
    .ticket-wrapper {
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 22px 60px rgba(0,0,0,.50), 0 0 0 1px rgba(255,255,255,.08);
        overflow: hidden;
        width: min(300px, calc(100vw - 2rem));
        position: relative;
    }

    .ticket-wrapper::before {
        content: '';
        display: block;
        height: 10px;
        background: repeating-linear-gradient(90deg, #0d1b2e 0 6px, transparent 6px 12px);
        opacity: .16;
    }

    .ticket {
        font-size: 9.2pt !important;
        padding: 12px 14px 14px !important;
    }
    .t-brand { font-size: 11pt !important; }
    .t-brand-sub { font-size: 7.8pt !important; }
    .t-folio { font-size: 9pt !important; padding: 4px 6px !important; border-radius: 4px; }
    .t-amount-big { font-size: 15pt !important; }
    .t-amount-lbl { font-size: 7pt !important; }
    .t-footer { font-size: 7.2pt !important; }

    /* Panel de acciones */
    .actions-panel {
        width: min(440px, 100%);
        display: flex;
        flex-direction: column;
        gap: .65rem;
    }

    .actions-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: .6rem;
    }

    .share-card {
        background: rgba(255,255,255,.06);
        border: 1px solid rgba(255,255,255,.12);
        border-radius: 14px;
        padding: .85rem;
        display: flex;
        flex-direction: column;
        gap: .55rem;
    }

    .share-card-title {
        color: rgba(255,255,255,.65);
        font-size: .72rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .10em;
        text-align: center;
    }

    .tbtn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        min-height: 44px;
        padding: .7rem 1rem;
        border: none;
        border-radius: 11px;
        font-family: inherit;
        font-size: .88rem;
        font-weight: 800;
        cursor: pointer;
        text-decoration: none;
        transition: transform .13s ease, filter .15s ease, background .15s ease;
        white-space: nowrap;
    }
    .tbtn:active { transform: scale(.98); }
    .tbtn svg { flex-shrink: 0; }

    .btn-pdf {
        background: linear-gradient(135deg, #0db88a 0%, #09926d 100%);
        color: #fff;
        box-shadow: 0 6px 18px rgba(13,184,138,.32);
    }
    .btn-pdf:hover { filter: brightness(1.07); }

    .btn-print {
        background: linear-gradient(135deg, #1a6fcf 0%, #1259b0 100%);
        color: #fff;
        box-shadow: 0 6px 18px rgba(26,111,207,.35);
    }
    .btn-print:hover { filter: brightness(1.07); }

    .btn-wa {
        background: #25D366;
        color: #072e15;
        box-shadow: 0 4px 14px rgba(37,211,102,.28);
    }
    .btn-wa:hover { filter: brightness(1.05); }

    .btn-mail {
        background: rgba(255,255,255,.13);
        color: #fff;
        border: 1px solid rgba(255,255,255,.22);
    }
    .btn-mail:hover { background: rgba(255,255,255,.20); }

    .btn-native-share {
        background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
        color: #fff;
        width: 100%;
        box-shadow: 0 4px 14px rgba(245,158,11,.28);
    }
    .btn-native-share:hover { filter: brightness(1.06); }

    .btn-back {
        background: rgba(255,255,255,.06);
        color: rgba(255,255,255,.80);
        border: 1px solid rgba(255,255,255,.14);
        width: 100%;
    }
    .btn-back:hover { background: rgba(255,255,255,.12); color: #fff; }

    .print-hint {
        color: rgba(255,255,255,.42);
        font-size: .74rem;
        text-align: center;
        line-height: 1.45;
        max-width: 380px;
    }

    .ticket-toast {
        position: fixed;
        bottom: calc(18px + env(safe-area-inset-bottom, 0px));
        left: 50%;
        transform: translateX(-50%) translateY(20px);
        background: #0db88a;
        color: #fff;
        padding: .65rem 1.1rem;
        border-radius: 999px;
        font-size: .84rem;
        font-weight: 700;
        box-shadow: 0 10px 28px rgba(0,0,0,.38);
        opacity: 0;
        pointer-events: none;
        transition: opacity .22s ease, transform .22s ease;
        z-index: 999;
        max-width: calc(100vw - 24px);
        text-align: center;
    }
    .ticket-toast.show {
        opacity: 1;
        transform: translateX(-50%) translateY(0);
    }

    @media (max-width: 420px) {
        body { padding: 1.1rem .85rem calc(1.4rem + env(safe-area-inset-bottom, 0px)); gap: .95rem; }
        .actions-row { grid-template-columns: 1fr; }
    }
}

/* ═══════════════════════════════════════════
   TICKET — base compartida (pantalla + impresión)
═══════════════════════════════════════════ */
.ticket {
    font-family: 'Courier New', 'Lucida Console', monospace;
    font-size: 7.5pt;
    line-height: 1.38;
    color: #000;
    background: #fff;
    width: 100%;
    padding: 5px 6px;
}

.t-brand {
    text-align: center;
    font-weight: bold;
    font-size: 9pt;
    letter-spacing: .08em;
    text-transform: uppercase;
    padding-bottom: 3px;
    border-bottom: 1px dashed #999;
    margin-bottom: 4px;
}
.t-brand-sub {
    text-align: center;
    font-size: 6.5pt;
    color: #555;
    margin-bottom: 4px;
}
.t-folio {
    text-align: center;
    font-size: 8pt;
    font-weight: bold;
    letter-spacing: .06em;
    background: #000;
    color: #fff;
    padding: 2px 4px;
    margin: 2px 0 6px;
}
.t-section {
    border-bottom: 1px dashed #bbb;
    padding-bottom: 4px;
    margin-bottom: 4px;
}
.t-section:last-child { border-bottom: none; }
.t-row {
    display: flex;
    justify-content: space-between;
    gap: 6px;
    padding: 1.5px 0;
}
.t-lbl {
    color: #555;
    flex-shrink: 0;
    max-width: 50%;
}
.t-val {
    font-weight: bold;
    text-align: right;
    word-break: break-word;
}
.t-val.accent { color: #000; }

.t-amount-box {
    text-align: center;
    border: 1.5px solid #000;
    border-radius: 4px;
    margin: 5px 0 5px;
    padding: 4px 0;
}
.t-amount-big {
    font-size: 12pt;
    font-weight: bold;
    letter-spacing: .04em;
}
.t-amount-lbl {
    font-size: 6pt;
    color: #555;
    text-transform: uppercase;
    letter-spacing: .08em;
}
.t-footer {
    text-align: center;
    font-size: 6pt;
    color: #666;
    padding-top: 4px;
    border-top: 1px dashed #bbb;
    margin-top: 4px;
}

/* ═══════════════════════════════════════════
   IMPRESIÓN TÉRMICA — 57mm x auto
═══════════════════════════════════════════ */
@media print {
    @page {
        size: 57mm auto;
        margin: 0;
    }
    html, body {
        width: 57mm;
        background: #fff !important;
        margin: 0;
        padding: 0;
    }
    .page-title, .actions-panel, .print-hint, .ticket-toast, .ticket-wrapper::before {
        display: none !important;
    }
    .ticket-wrapper {
        box-shadow: none !important;
        border-radius: 0 !important;
        width: 57mm !important;
        margin: 0 !important;
    }
    .ticket {
        font-size: 7.5pt !important;
        padding: 3px 4px !important;
    }
}
</style>
</head>
<body>

@php
    $t            = $ticket;
    $ticketNumber = $t['ticket_number'] ?? '—';
    $paymentId    = $t['payment_id'] ?? request()->query('payment_id');
    $clientName   = $t['client_name'] ?? '—';
    $clientNum    = $t['client_number'] ?? '—';
    $clientPhone  = preg_replace('/\D+/', '', (string) ($t['client_phone'] ?? ''));
    $amountPaid   = number_format((float) ($t['amount_paid'] ?? 0), 2);
    $totalAmount  = number_format((float) ($t['total_amount'] ?? 0), 2);
    $remaining    = number_format((float) ($t['remaining'] ?? 0), 2);
    $payNum       = $t['payment_number'] ?? '—';
    $payTotal     = $t['payments_total'] ?? '—';
    $methodMap    = ['CASH' => 'Efectivo', 'TRANSFER' => 'Transferencia', 'CARD' => 'Tarjeta', 'OTHER' => 'Otro'];
    $method       = $methodMap[$t['payment_method'] ?? ''] ?? ($t['payment_method'] ?? '—');
    $loanId       = $t['loan_id'] ?? 0;
    $paidAtIso    = $t['paid_at_iso'] ?? null;
    $paidAtFmt    = $t['paid_at'] ?? '';

    $pdfDownloadUrl = route('loans.ticket.pdf', array_filter([
        'loanId'        => $loanId,
        'ticket_number' => ($ticketNumber !== '—' ? $ticketNumber : null),
        'payment_id'    => $paymentId,
    ]));
@endphp

<div class="page-title">Comprobante oficial de pago — MYBANK</div>

<div class="ticket-wrapper" id="ticketEl">
    <div class="ticket">
        <div class="t-brand">★ MYBANK ★</div>
        <div class="t-brand-sub">Financiera · Comprobante de pago</div>

        <div class="t-folio"># {{ $ticketNumber }}</div>

        <div class="t-section">
            <div class="t-row">
                <span class="t-lbl">No. Cliente</span>
                <span class="t-val">{{ $clientNum }}</span>
            </div>
            <div class="t-row">
                <span class="t-lbl">Nombre</span>
                <span class="t-val">{{ mb_strimwidth($clientName, 0, 24, '…') }}</span>
            </div>
        </div>

        <div class="t-amount-box">
            <div class="t-amount-lbl">Importe recibido</div>
            <div class="t-amount-big">${{ $amountPaid }}</div>
            <div class="t-amount-lbl">{{ $method }}</div>
        </div>

        <div class="t-section">
            <div class="t-row">
                <span class="t-lbl">Pago No.</span>
                <span class="t-val accent">{{ $payNum }} / {{ $payTotal }}</span>
            </div>
            <div class="t-row">
                <span class="t-lbl">Total crédito</span>
                <span class="t-val">${{ $totalAmount }}</span>
            </div>
            <div class="t-row">
                <span class="t-lbl">Adeudo restante</span>
                <span class="t-val accent">${{ $remaining }}</span>
            </div>
        </div>

        @if(!empty($t['notes']))
        <div class="t-section">
            <div class="t-row">
                <span class="t-lbl">Nota</span>
                <span class="t-val" style="font-weight:normal;">{{ mb_strimwidth($t['notes'], 0, 28, '…') }}</span>
            </div>
        </div>
        @endif

        <div class="t-footer">
            <span id="ticket-datetime">{{ $paidAtFmt }}</span><br>
            Conserve este comprobante<br>
            ¡Gracias por su pago!
        </div>
    </div>
</div>

{{-- PANEL DE DESCARGA, IMPRESIÓN Y COMPARTICIÓN (PDF / WHATSAPP / CORREO) --}}
<div class="actions-panel">
    <div class="actions-row">
        <a class="tbtn btn-pdf" id="btnDownloadPdf" href="{{ $pdfDownloadUrl }}" download="Comprobante-{{ $ticketNumber }}.pdf">
            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/>
            </svg>
            Descargar PDF
        </a>
        <button type="button" class="tbtn btn-print" onclick="window.print()">
            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/>
                <rect x="6" y="14" width="12" height="8" rx="1"/>
            </svg>
            Imprimir 57 mm
        </button>
    </div>

    <div class="share-card">
        <div class="share-card-title">Compartir comprobante</div>

        {{-- Botón de envío directo del archivo PDF mediante el menú nativo (Android / iPhone / navegadores compatibles) --}}
        <button type="button" class="tbtn btn-native-share" id="btnNativePdfShare" onclick="sharePdfFileNative()" style="display:none;">
            <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.3">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
            </svg>
            Enviar archivo PDF (WhatsApp / Correo)
        </button>

        <div class="actions-row">
            <button type="button" class="tbtn btn-wa" onclick="shareViaWhatsApp()">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.82 14.01c-.24.68-1.41 1.3-1.97 1.38-.51.08-1.15.11-1.86-.12-.43-.14-.98-.32-1.69-.63-2.97-1.28-4.91-4.27-5.06-4.47-.15-.2-1.21-1.61-1.21-3.07 0-1.46.76-2.18 1.03-2.48.27-.3.59-.37.79-.37.2 0 .4.01.57.01.18 0 .43-.07.67.51.24.59.83 2.03.9 2.18.07.15.12.32.02.52-.1.2-.15.32-.3.49-.15.17-.31.38-.44.51-.15.15-.3.31-.13.61.17.3.76 1.26 1.64 2.04 1.13 1.01 2.08 1.32 2.38 1.47.3.15.47.12.65-.07.17-.2.74-.86.94-1.16.2-.3.4-.25.67-.15.27.1 1.73.82 2.03.97.3.15.49.22.57.35.07.12.07.72-.17 1.4z"/>
                </svg>
                WhatsApp
            </button>

            <button type="button" class="tbtn btn-mail" onclick="shareViaEmail()">
                <svg width="17" height="17" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                Por Correo
            </button>
        </div>
    </div>

    <a class="tbtn btn-back" href="{{ route('loans.show', ['loanId' => $loanId]) }}">
        ← Volver al préstamo
    </a>
</div>

<div class="print-hint">
    Para impresora térmica selecciona papel <strong style="color:rgba(255,255,255,.72);">57 mm</strong> y desactiva encabezados.<br>
    Para guardar o enviar el recibo digital usa <strong style="color:rgba(255,255,255,.72);">Descargar PDF</strong>, <strong style="color:rgba(255,255,255,.72);">WhatsApp</strong> o <strong style="color:rgba(255,255,255,.72);">Correo</strong>.
</div>

<div class="ticket-toast" id="ticketToast"></div>

<script>
(function() {
    var TICKET_DATA = {
        folio:       @json($ticketNumber),
        clientName:  @json($clientName),
        clientNum:   @json($clientNum),
        clientPhone: @json($clientPhone),
        amountPaid:  @json($amountPaid),
        method:      @json($method),
        payNum:      @json((string) $payNum),
        payTotal:    @json((string) $payTotal),
        totalAmount: @json($totalAmount),
        remaining:   @json($remaining),
        notes:       @json($t['notes'] ?? ''),
        paidAtFmt:   @json($paidAtFmt),
        paidAtIso:   @json($paidAtIso),
        pdfUrl:      @json($pdfDownloadUrl)
    };

    function notifyTicket(msg) {
        var el = document.getElementById('ticketToast');
        if (!el) return;
        el.textContent = msg;
        el.classList.add('show');
        clearTimeout(el._t);
        el._t = setTimeout(function() { el.classList.remove('show'); }, 3800);
    }

    // Actualizar hora local del dispositivo
    if (TICKET_DATA.paidAtIso) {
        try {
            var d = new Date(TICKET_DATA.paidAtIso);
            if (!isNaN(d.getTime())) {
                var formattedLocal = d.toLocaleDateString('es-MX', {
                    day: '2-digit', month: '2-digit', year: 'numeric'
                }) + ' ' + d.toLocaleTimeString('es-MX', {
                    hour: '2-digit', minute: '2-digit', hour12: false
                });
                TICKET_DATA.paidAtFmt = formattedLocal;
                var dtEl = document.getElementById('ticket-datetime');
                if (dtEl) dtEl.textContent = formattedLocal;
            }
        } catch (e) {}
    }

    function buildReceiptMessage() {
        var lines = [
            '★ *MYBANK — COMPROBANTE DE PAGO* ★',
            'Folio: *' + TICKET_DATA.folio + '*',
            'Fecha: ' + TICKET_DATA.paidAtFmt,
            '────────────────────────',
            'Cliente: *' + TICKET_DATA.clientName + '* (' + TICKET_DATA.clientNum + ')',
            'Importe recibido: *$' + TICKET_DATA.amountPaid + '* (' + TICKET_DATA.method + ')',
            'Pago No.: ' + TICKET_DATA.payNum + ' de ' + TICKET_DATA.payTotal,
            'Total crédito: $' + TICKET_DATA.totalAmount,
            'Adeudo restante: *$' + TICKET_DATA.remaining + '*'
        ];
        if (TICKET_DATA.notes) {
            lines.push('Nota: ' + TICKET_DATA.notes);
        }
        lines.push('────────────────────────');
        lines.push('¡Gracias por su pago!');
        return lines.join('\n');
    }

    var cachedPdfBlob = null;
    async function fetchPdfFile() {
        if (!cachedPdfBlob) {
            var resp = await fetch(TICKET_DATA.pdfUrl, { credentials: 'same-origin' });
            if (resp.status === 401 || (resp.url && resp.url.indexOf('/login') !== -1)) {
                window.location.replace('/login');
                throw new Error('Sesión expirada');
            }
            if (!resp.ok) throw new Error('No se pudo obtener el PDF');
            var ct = (resp.headers.get('content-type') || '').toLowerCase();
            if (ct.indexOf('pdf') === -1) throw new Error('Respuesta no válida');
            cachedPdfBlob = await resp.blob();
        }
        var fileName = 'Comprobante-' + TICKET_DATA.folio + '.pdf';
        return new File([cachedPdfBlob], fileName, { type: 'application/pdf' });
    }

    function triggerLocalPdfDownload() {
        var a = document.createElement('a');
        a.href = TICKET_DATA.pdfUrl;
        a.download = 'Comprobante-' + TICKET_DATA.folio + '.pdf';
        document.body.appendChild(a);
        a.click();
        a.remove();
    }

    // Detectar soporte nativo para compartir archivos PDF (Android Chrome, iPhone Safari iOS 15+, Edge/macOS)
    try {
        if (navigator.share && navigator.canShare) {
            var probe = new File([new Uint8Array([37, 80, 68, 70])], 'test.pdf', { type: 'application/pdf' });
            if (navigator.canShare({ files: [probe] })) {
                var nativeBtn = document.getElementById('btnNativePdfShare');
                if (nativeBtn) nativeBtn.style.display = 'inline-flex';
            }
        }
    } catch (e) {}

    window.sharePdfFileNative = async function() {
        try {
            notifyTicket('Preparando archivo PDF...');
            var pdfFile = await fetchPdfFile();
            await navigator.share({
                title: 'Comprobante ' + TICKET_DATA.folio + ' — MYBANK',
                text: buildReceiptMessage().replace(/\*/g, ''),
                files: [pdfFile]
            });
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            triggerLocalPdfDownload();
            notifyTicket('PDF descargado en tu dispositivo.');
        }
    };

    window.shareViaWhatsApp = async function() {
        var msg = buildReceiptMessage();
        var isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');

        // En escritorio descargamos automáticamente el PDF para que quede listo para arrastrar al chat
        if (!isMobile) {
            triggerLocalPdfDownload();
            notifyTicket('PDF descargado · Puedes adjuntarlo en el chat de WhatsApp.');
        }

        // Si el cliente tiene teléfono de 10 dígitos, dirigir directo a su WhatsApp (+52 en México)
        var phoneTarget = '';
        if (TICKET_DATA.clientPhone && TICKET_DATA.clientPhone.length === 10) {
            phoneTarget = '52' + TICKET_DATA.clientPhone;
        } else if (TICKET_DATA.clientPhone && TICKET_DATA.clientPhone.length > 10) {
            phoneTarget = TICKET_DATA.clientPhone;
        }

        var waUrl = 'https://wa.me/' + phoneTarget + '?text=' + encodeURIComponent(msg);
        window.open(waUrl, '_blank', 'noopener,noreferrer');
    };

    window.shareViaEmail = async function() {
        var plainBody = buildReceiptMessage().replace(/\*/g, '');
        var subject = 'Comprobante de pago ' + TICKET_DATA.folio + ' — MYBANK';

        triggerLocalPdfDownload();
        notifyTicket('PDF descargado · Adjúntalo en tu correo.');

        var mailUrl = 'mailto:?subject=' + encodeURIComponent(subject)
            + '&body=' + encodeURIComponent(plainBody + '\n\n(Se descargó el archivo PDF del comprobante para adjuntarlo a este correo).');
        setTimeout(function() {
            window.location.href = mailUrl;
        }, 250);
    };

    var params = new URLSearchParams(window.location.search);
    if (params.get('autoprint') === '1') {
        window.addEventListener('load', function() {
            setTimeout(function() { window.print(); }, 400);
        });
    }
})();
</script>

</body>
</html>
