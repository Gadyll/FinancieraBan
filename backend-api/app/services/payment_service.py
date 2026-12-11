import os
from datetime import datetime, timezone
from decimal import Decimal, ROUND_HALF_UP

from sqlalchemy import func
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from app.models.client import Client
from app.models.loan import Loan, LoanStatus
from app.models.loan_schedule import LoanSchedule, ScheduleStatus
from app.models.payment import Payment, PaymentMethod
from app.models.ticket import Ticket
from app.services.ticket_pdf import render_ticket_pdf
from app.utils.timezone import local_now


def _money(v: Decimal) -> Decimal:
    return Decimal(str(v)).quantize(Decimal("0.01"), rounding=ROUND_HALF_UP)


def generate_ticket_number(db: Session) -> str:
    today = local_now().strftime("%Y%m%d")
    prefix = f"MYB-{today}-"

    last = (
        db.query(Ticket.ticket_number)
        .filter(Ticket.ticket_number.like(f"{prefix}%"))
        .order_by(Ticket.id.desc())
        .first()
    )

    if not last or not last[0]:
        return f"{prefix}000001"

    try:
        last_num = int(last[0].split("-")[-1])
    except ValueError:
        last_num = 0
    return f"{prefix}{last_num + 1:06d}"


def _get_schedule_chain(
    db: Session,
    loan_id: int,
    start_schedule_id: int | None,
) -> list[LoanSchedule]:
    rows = (
        db.query(LoanSchedule)
        .filter(LoanSchedule.loan_id == loan_id)
        .order_by(LoanSchedule.installment_number.asc())
        .with_for_update()
        .all()
    )

    if not rows:
        return []

    if start_schedule_id is None:
        return rows

    idx = next((i for i, r in enumerate(rows) if r.id == start_schedule_id), None)
    if idx is None:
        raise ValueError("La cuota seleccionada (schedule_id) no pertenece a este préstamo.")
    return rows[idx:]


def apply_amount_across_schedule(
    db: Session,
    loan: Loan,
    schedule_rows: list[LoanSchedule],
    amount_paid: Decimal,
) -> list[dict]:
    """
    Aplica el monto pagado a una o varias cuotas pendientes en orden.
    - Bloquea sobrepagos que superen el saldo pendiente real.
    - Si todas las cuotas del préstamo quedan PAID, marca loan.status = PAID.
    """
    remaining = _money(amount_paid)
    if remaining <= Decimal("0.00"):
        raise ValueError("El monto del pago debe ser mayor a $0.00.")

    unpaid_rows = [
        s for s in schedule_rows
        if str(s.status.value if hasattr(s.status, "value") else s.status) != "PAID"
        and _money(s.amount_due) > Decimal("0.00")
    ]
    if not unpaid_rows:
        raise ValueError("No hay cuotas pendientes para aplicar el pago.")

    max_applicable = sum((_money(s.amount_due) for s in unpaid_rows), Decimal("0.00"))
    if remaining > max_applicable:
        raise ValueError(
            f"El monto ingresado (${remaining:,.2f}) excede el saldo pendiente aplicable (${max_applicable:,.2f})."
        )

    applied_detail: list[dict] = []
    now_utc = datetime.now(timezone.utc)

    for s in unpaid_rows:
        if remaining <= Decimal("0.00"):
            break

        due = _money(s.amount_due)
        pay_here = due if remaining >= due else remaining
        new_due = _money(due - pay_here)

        s.amount_due = new_due
        if new_due == Decimal("0.00"):
            s.status = ScheduleStatus.PAID
            s.paid_at = now_utc
        else:
            s.status = ScheduleStatus.PARTIAL

        status_str = s.status.value if hasattr(s.status, "value") else str(s.status)
        applied_detail.append(
            {
                "schedule_id": s.id,
                "installment": s.installment_number,
                "due_date": str(s.due_date),
                "paid": str(pay_here),
                "remaining_due": str(new_due),
                "status": status_str,
            }
        )

        remaining = _money(remaining - pay_here)

    db.flush()

    not_paid = (
        db.query(func.count(LoanSchedule.id))
        .filter(LoanSchedule.loan_id == loan.id)
        .filter(LoanSchedule.status != ScheduleStatus.PAID)
        .scalar()
    )
    if (not_paid or 0) == 0:
        loan.status = LoanStatus.PAID

    return applied_detail


def _normalize_payment_method(method: str | None) -> PaymentMethod:
    raw = (method or "CASH").strip().upper()
    try:
        return PaymentMethod(raw)
    except ValueError as e:
        raise ValueError(f"Método de pago inválido: '{raw}'.") from e


def build_ticket_pdf_payload(
    client: Client | None,
    loan: Loan,
    amount_paid: Decimal,
    payment_method: str,
    applied: list[dict],
) -> dict:
    freq_val = loan.frequency.value if hasattr(loan.frequency, "value") else str(loan.frequency)
    return {
        "client": {
            "full_name": getattr(client, "full_name", ""),
            "client_number": getattr(client, "client_number", ""),
        },
        "loan": {
            "cycle_number": loan.cycle_number,
            "principal_amount": str(loan.principal_amount),
            "interest_rate": str(loan.interest_rate),
            "total_amount": str(loan.total_amount),
            "payment_amount": str(loan.payment_amount),
            "frequency": freq_val,
            "payments_count": loan.payments_count,
        },
        "payment": {
            "amount_paid": str(_money(amount_paid)),
            "payment_method": payment_method,
        },
        "applied": applied,
    }


def create_payment_ticket_pdf(
    db: Session,
    loan_id: int,
    schedule_id: int | None,
    user_id: int,
    amount_paid: Decimal,
    payment_method: str | None,
    notes: str | None,
    generated_by: str,
    base_dir: str | None = None,
) -> tuple[Payment, Ticket, list[dict], str]:
    if not base_dir:
        base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))

    loan = db.query(Loan).filter(Loan.id == loan_id).with_for_update().first()
    if not loan:
        raise ValueError("Préstamo no encontrado.")

    loan_status_val = loan.status.value if hasattr(loan.status, "value") else str(loan.status)
    if loan_status_val not in ("ACTIVE", "LATE"):
        raise ValueError("No se pueden registrar pagos en un préstamo liquidado o cancelado.")

    method_enum = _normalize_payment_method(payment_method)
    clean_amount = _money(amount_paid)

    chain = _get_schedule_chain(db, loan_id, schedule_id)
    applied = apply_amount_across_schedule(db, loan, chain, clean_amount)

    payment = Payment(
        loan_id=loan_id,
        schedule_id=schedule_id,
        user_id=user_id,
        amount_paid=clean_amount,
        paid_at=datetime.now(timezone.utc),
        payment_method=method_enum,
        notes=notes.strip() if notes else None,
    )
    db.add(payment)
    db.flush()

    ticket_number = generate_ticket_number(db)
    rel_pdf_path = os.path.join("storage", "tickets", f"{ticket_number}.pdf").replace("\\", "/")

    ticket = Ticket(
        ticket_number=ticket_number,
        payment_id=payment.id,
        generated_by=generated_by,
        pdf_path=rel_pdf_path,
    )
    db.add(ticket)

    try:
        db.commit()
    except IntegrityError:
        db.rollback()
        raise ValueError("Conflicto concurrente al generar el folio del ticket. Intenta de nuevo.")

    client = db.query(Client).filter(Client.id == loan.client_id).first()
    rem_balance = (
        db.query(func.coalesce(func.sum(LoanSchedule.amount_due), 0))
        .filter(LoanSchedule.loan_id == loan.id, LoanSchedule.status != ScheduleStatus.PAID)
        .scalar()
    )
    pay_count = db.query(func.count(Payment.id)).filter(Payment.loan_id == loan.id).scalar()
    pdf_abs_path = os.path.join(base_dir, "storage", "tickets", f"{ticket_number}.pdf")
    payload = build_ticket_pdf_payload(
        client=client,
        loan=loan,
        amount_paid=clean_amount,
        payment_method=method_enum.value,
        applied=applied,
    )
    payload["loan"]["remaining_balance"] = str(rem_balance or 0)
    payload["payment"]["payment_number"] = int(pay_count or 1)
    payload["payment"]["notes"] = payment.notes or ""
    payload["payment"]["paid_at_formatted"] = local_now().strftime("%d/%m/%Y %H:%M")
    render_ticket_pdf(pdf_abs_path, ticket_number, payload)

    pdf_url = f"/api/v1/tickets/{ticket_number}/pdf"

    db.refresh(payment)
    db.refresh(ticket)
    return payment, ticket, applied, pdf_url
