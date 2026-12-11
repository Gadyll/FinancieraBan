from datetime import date
import os
import re

from fastapi import APIRouter, Depends, HTTPException, Query
from fastapi.responses import FileResponse
from sqlalchemy import func
from sqlalchemy.orm import Session

from app.core.dependencies import ensure_client_access, get_current_user, is_admin
from app.database.session import get_db
from app.models.client import Client
from app.models.client_assignment import ClientAssignment
from app.models.loan import Loan
from app.models.loan_schedule import LoanSchedule, ScheduleStatus
from app.models.loan_surcharge import LoanSurcharge
from app.models.payment import Payment
from app.models.ticket import Ticket
from app.models.user import User
from app.services.payment_service import build_ticket_pdf_payload
from app.services.ticket_pdf import render_ticket_pdf
from app.utils.timezone import as_local, local_day_utc_bounds

router = APIRouter(prefix="/tickets", tags=["tickets"])

_TICKET_PATTERN = re.compile(r"^[A-Z]{3}-\d{8}-\d{6}$")


@router.get("/recent")
def recent_tickets(
    limit: int = Query(default=10, ge=1, le=50),
    date: date | None = Query(default=None, description="Filtra por fecha (YYYY-MM-DD)"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    q = db.query(Ticket).join(Payment, Payment.id == Ticket.payment_id)

    if not is_admin(current_user):
        q = (
            q.join(Loan, Loan.id == Payment.loan_id)
            .join(ClientAssignment, ClientAssignment.client_id == Loan.client_id)
            .filter(
                ClientAssignment.user_id == current_user.id,
                ClientAssignment.is_active.is_(True),
            )
        )

    if date:
        start, end = local_day_utc_bounds(date)
        q = q.filter(Payment.paid_at >= start, Payment.paid_at <= end)

    tickets = q.order_by(Ticket.id.desc()).limit(limit).all()

    return [
        {
            "ticket_number": t.ticket_number,
            "created_at": t.created_at,
            "payment_id": t.payment_id,
            "generated_by": t.generated_by.value if hasattr(t.generated_by, "value") else str(t.generated_by),
        }
        for t in tickets
    ]


@router.get("/{ticket_number}/pdf", summary="Descarga autenticada del comprobante PDF")
def get_ticket_pdf(
    ticket_number: str,
    refresh: bool = Query(default=False, description="Regenera el PDF con datos y formato actualizados"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    clean_folio = ticket_number.strip().upper()
    if not _TICKET_PATTERN.fullmatch(clean_folio):
        raise HTTPException(status_code=400, detail="Formato de folio de ticket inválido.")

    row = (
        db.query(Ticket, Payment, Loan)
        .join(Payment, Payment.id == Ticket.payment_id)
        .join(Loan, Loan.id == Payment.loan_id)
        .filter(Ticket.ticket_number == clean_folio)
        .first()
    )
    if not row:
        raise HTTPException(status_code=404, detail="Ticket no encontrado.")

    ticket, payment, loan = row
    ensure_client_access(db, current_user, loan.client_id)

    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", "..", ".."))
    tickets_dir = os.path.abspath(os.path.join(base_dir, "storage", "tickets"))
    pdf_path = os.path.abspath(os.path.join(tickets_dir, f"{ticket.ticket_number}.pdf"))

    # Defensa en profundidad contra path traversal
    if os.path.commonpath([tickets_dir, pdf_path]) != tickets_dir:
        raise HTTPException(status_code=400, detail="Ruta de ticket inválida.")

    if refresh or not os.path.isfile(pdf_path):
        client = db.query(Client).filter(Client.id == loan.client_id).first()
        method_str = (
            payment.payment_method.value
            if hasattr(payment.payment_method, "value")
            else str(payment.payment_method or "CASH")
        )
        rem_balance = (
            db.query(func.coalesce(func.sum(LoanSchedule.amount_due), 0))
            .filter(LoanSchedule.loan_id == loan.id, LoanSchedule.status != ScheduleStatus.PAID)
            .scalar()
        )
        pay_number = (
            db.query(func.count(Payment.id))
            .outerjoin(LoanSurcharge, LoanSurcharge.payment_id == Payment.id)
            .filter(
                Payment.loan_id == loan.id,
                LoanSurcharge.id.is_(None),
                Payment.id <= payment.id,
            )
            .scalar()
        )
        payload = build_ticket_pdf_payload(
            client=client,
            loan=loan,
            amount_paid=payment.amount_paid,
            payment_method=method_str,
            applied=[],
        )
        payload["loan"]["remaining_balance"] = str(rem_balance or 0)
        payload["payment"]["payment_number"] = int(pay_number or 1)
        payload["payment"]["notes"] = payment.notes or ""
        if payment.paid_at:
            local_dt = as_local(payment.paid_at)
            if local_dt:
                payload["payment"]["paid_at_formatted"] = local_dt.strftime("%d/%m/%Y %H:%M")

        render_ticket_pdf(pdf_path, ticket.ticket_number, payload)

    return FileResponse(
        path=pdf_path,
        media_type="application/pdf",
        filename=f"Comprobante-{ticket.ticket_number}.pdf",
    )
