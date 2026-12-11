import os
from datetime import timezone
from decimal import Decimal

from reportlab.lib import colors
from reportlab.lib.units import mm
from reportlab.pdfgen import canvas

from app.utils.timezone import local_now

_METHOD_LABELS = {
    "CASH": "Efectivo",
    "TRANSFER": "Transferencia",
    "CARD": "Tarjeta",
    "OTHER": "Otro",
}

_FREQ_LABELS = {
    "WEEKLY": "Semanal",
    "BIWEEKLY": "Quincenal",
    "MONTHLY": "Mensual",
    "YEARLY": "Anual",
}


def _fmt_money(val) -> str:
    try:
        return f"${Decimal(str(val or 0)):,.2f}"
    except Exception:
        return "$0.00"


def _truncate(text: str, max_chars: int = 28) -> str:
    s = str(text or "—").strip()
    if len(s) <= max_chars:
        return s
    return s[: max_chars - 1] + "…"


def render_ticket_pdf(
    file_path: str,
    ticket_number: str,
    payload: dict,
) -> None:
    """
    Genera un comprobante PDF limpio, profesional y legible en formato 80 mm
    con altura dinámica ajustada al contenido, listo para guardar, compartir
    por WhatsApp / Correo o imprimir.
    """
    client = payload.get("client", {}) or {}
    loan = payload.get("loan", {}) or {}
    pay = payload.get("payment", {}) or {}
    applied = payload.get("applied", []) or []

    notes = str(pay.get("notes") or "").strip()
    applied_slice = applied[:12]

    # Cálculo dinámico de altura para evitar espacio en blanco innecesario
    base_height_mm = 132
    if notes:
        base_height_mm += 10
    if applied_slice:
        base_height_mm += 8 + (len(applied_slice) * 4.5)

    width = 80 * mm
    height = max(128, base_height_mm) * mm
    margin = 5.5 * mm
    inner_w = width - (2 * margin)

    os.makedirs(os.path.dirname(file_path), exist_ok=True)
    c = canvas.Canvas(file_path, pagesize=(width, height))
    c.setTitle(f"Comprobante {ticket_number} - MYBANK")

    y = height - 7 * mm

    # ── Encabezado de marca ──
    c.setFillColor(colors.HexColor("#0d1b2e"))
    c.setFont("Helvetica-Bold", 12)
    c.drawCentredString(width / 2, y, "MYBANK")
    y -= 4.3 * mm

    c.setFillColor(colors.HexColor("#4a5568"))
    c.setFont("Helvetica", 7.5)
    c.drawCentredString(width / 2, y, "Financiera · Comprobante Oficial de Pago")
    y -= 5.5 * mm

    # Banda destacada con folio del ticket
    folio_h = 6.8 * mm
    c.setFillColor(colors.HexColor("#1259b0"))
    c.roundRect(margin, y - folio_h + 1.8 * mm, inner_w, folio_h, 1.8 * mm, stroke=0, fill=1)
    c.setFillColor(colors.white)
    c.setFont("Helvetica-Bold", 8.5)
    c.drawCentredString(width / 2, y - 2.6 * mm, f"FOLIO: {ticket_number}")
    y -= (folio_h + 3.2 * mm)

    def draw_divider():
        nonlocal y
        c.setStrokeColor(colors.HexColor("#cbd5e1"))
        c.setDash(2, 2)
        c.setLineWidth(0.6)
        c.line(margin, y, width - margin, y)
        c.setDash()
        y -= 4.2 * mm

    def draw_kv(label: str, value: str, bold_val: bool = True, val_color: str = "#0d1b2e"):
        nonlocal y
        c.setFillColor(colors.HexColor("#64748b"))
        c.setFont("Helvetica", 7.8)
        c.drawString(margin, y, label)

        c.setFillColor(colors.HexColor(val_color))
        c.setFont("Helvetica-Bold" if bold_val else "Helvetica", 8.0)
        c.drawRightString(width - margin, y, value)
        y -= 4.4 * mm

    # Fecha de pago
    paid_at_str = str(pay.get("paid_at_formatted") or "").strip()
    if not paid_at_str:
        paid_at_str = local_now().strftime("%d/%m/%Y %H:%M")

    draw_kv("Fecha y hora:", paid_at_str, bold_val=True)
    draw_divider()

    # ── Datos del Cliente ──
    draw_kv("No. Cliente:", _truncate(client.get("client_number") or "—", 24))
    draw_kv("Cliente:", _truncate(client.get("full_name") or "—", 25))
    draw_divider()

    # ── Recuadro de Importe Recibido ──
    method_raw = str(pay.get("payment_method") or "CASH").upper()
    method_lbl = _METHOD_LABELS.get(method_raw, method_raw)
    amount_paid_fmt = _fmt_money(pay.get("amount_paid", 0))

    box_h = 17.5 * mm
    box_top = y + 1.5 * mm
    c.setFillColor(colors.HexColor("#f0fdf9"))
    c.setStrokeColor(colors.HexColor("#0db88a"))
    c.setLineWidth(1.0)
    c.roundRect(margin, box_top - box_h, inner_w, box_h, 2.2 * mm, stroke=1, fill=1)

    c.setFillColor(colors.HexColor("#065f46"))
    c.setFont("Helvetica-Bold", 6.8)
    c.drawCentredString(width / 2, box_top - 4.3 * mm, "IMPORTE RECIBIDO")

    c.setFillColor(colors.HexColor("#0d1b2e"))
    c.setFont("Helvetica-Bold", 14)
    c.drawCentredString(width / 2, box_top - 10.6 * mm, amount_paid_fmt)

    c.setFillColor(colors.HexColor("#0b9272"))
    c.setFont("Helvetica-Bold", 7.4)
    c.drawCentredString(width / 2, box_top - 15.0 * mm, f"Método: {method_lbl}")

    y = box_top - box_h - 4.5 * mm

    # ── Resumen del Préstamo ──
    freq_raw = str(loan.get("frequency") or "").upper()
    freq_lbl = _FREQ_LABELS.get(freq_raw, freq_raw or "—")
    pay_num = pay.get("payment_number")
    payments_count = loan.get("payments_count") or "—"

    draw_kv("Ciclo / Frecuencia:", f"Ciclo #{loan.get('cycle_number', '1')} · {freq_lbl}")
    if pay_num:
        draw_kv("Pago registrado:", f"{pay_num} de {payments_count}")
    else:
        draw_kv("Plan de pagos:", f"{payments_count} cuotas de {_fmt_money(loan.get('payment_amount', 0))}")

    draw_kv("Total del crédito:", _fmt_money(loan.get("total_amount", 0)))
    if "remaining_balance" in loan and loan.get("remaining_balance") is not None:
        draw_kv("Adeudo restante:", _fmt_money(loan.get("remaining_balance", 0)), val_color="#1259b0")

    if notes:
        draw_divider()
        draw_kv("Nota:", _truncate(notes, 27), bold_val=False)

    # ── Desglose de cuotas aplicadas (si existe) ──
    if applied_slice:
        draw_divider()
        c.setFillColor(colors.HexColor("#475569"))
        c.setFont("Helvetica-Bold", 7.2)
        c.drawString(margin, y, "CUOTAS APLICADAS:")
        y -= 4.0 * mm
        for a in applied_slice:
            inst = a.get("installment", "?")
            due = a.get("due_date", "")
            paid_part = _fmt_money(a.get("paid", 0))
            rem_part = _fmt_money(a.get("remaining_due", 0))
            draw_kv(f"Cuota #{inst} ({due})", f"{paid_part} (Resta {rem_part})", bold_val=False)

    draw_divider()

    # ── Pie del comprobante ──
    c.setFillColor(colors.HexColor("#475569"))
    c.setFont("Helvetica-Bold", 7.5)
    c.drawCentredString(width / 2, y, "¡Gracias por su pago!")
    y -= 3.8 * mm
    c.setFillColor(colors.HexColor("#94a3b8"))
    c.setFont("Helvetica", 6.7)
    c.drawCentredString(width / 2, y, "Conserve este comprobante para cualquier aclaración.")

    c.showPage()
    c.save()
