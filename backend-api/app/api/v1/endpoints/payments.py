import os
from fastapi import APIRouter, Depends, HTTPException, Request, status
from sqlalchemy.orm import Session

from app.core.dependencies import ensure_client_access, get_current_user
from app.database.session import get_db
from app.models.client import Client
from app.models.loan import Loan
from app.models.loan_surcharge import LoanSurcharge
from app.models.payment import Payment
from app.models.ticket import Ticket
from app.models.user import User
from app.schemas.payment import (
    PaymentCreate,
    PaymentListItem,
    PaymentOut,
    PaymentWithTicketOut,
    TicketOut,
)
from app.services.payment_service import create_payment_ticket_pdf

router = APIRouter(prefix="/payments")


@router.post("", response_model=PaymentWithTicketOut, status_code=status.HTTP_201_CREATED)
def create_payment(
    data: PaymentCreate,
    request: Request,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == data.loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", "..", ".."))

    try:
        payment, ticket, applied, pdf_url = create_payment_ticket_pdf(
            db=db,
            loan_id=data.loan_id,
            schedule_id=data.schedule_id,
            user_id=current_user.id,
            amount_paid=data.amount_paid,
            payment_method=data.payment_method,
            notes=data.notes,
            generated_by=current_user.role.value if hasattr(current_user.role, "value") else str(current_user.role),
            base_dir=base_dir,
        )
    except ValueError as e:
        raise HTTPException(status_code=400, detail=str(e))

    ticket_out = TicketOut.model_validate(ticket)
    ticket_out.pdf_url = str(request.base_url).rstrip("/") + pdf_url

    return {
        "payment": PaymentOut.model_validate(payment),
        "ticket": ticket_out,
        "applied": applied,
    }


@router.get("/by-loan/{loan_id}", response_model=list[PaymentListItem])
def list_payments_by_loan(
    loan_id: int,
    request: Request,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    # Pagos del principal (excluye recargos aislados) ordenados cronológicamente para numerar 1..N
    rows_asc = (
        db.query(Payment, Ticket, User.username)
        .join(Ticket, Ticket.payment_id == Payment.id)
        .outerjoin(User, User.id == Payment.user_id)
        .outerjoin(LoanSurcharge, LoanSurcharge.payment_id == Payment.id)
        .filter(
            Payment.loan_id == loan_id,
            LoanSurcharge.id.is_(None),
        )
        .order_by(Payment.id.asc())
        .all()
    )

    base = str(request.base_url).rstrip("/")
    numbered = []
    for idx, (p, t, collector_uname) in enumerate(rows_asc, start=1):
        method_str = p.payment_method.value if hasattr(p.payment_method, "value") else str(p.payment_method or "CASH")
        numbered.append(
            PaymentListItem(
                id=p.id,
                payment_number=idx,
                loan_id=p.loan_id,
                client_id=loan.client_id,
                cycle_number=loan.cycle_number,
                schedule_id=p.schedule_id,
                amount_paid=p.amount_paid,
                payment_method=method_str,
                notes=p.notes,
                collector_username=collector_uname,
                paid_at=p.paid_at,
                ticket_number=t.ticket_number,
                pdf_url=f"{base}/api/v1/tickets/{t.ticket_number}/pdf",
            )
        )

    # Retornar del más reciente al más antiguo manteniendo su payment_number real (1..N)
    numbered.reverse()
    return numbered


@router.get("/by-client/{client_id}", response_model=list[PaymentListItem])
def list_payments_by_client(
    client_id: int,
    request: Request,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    client = db.query(Client.id).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    ensure_client_access(db, current_user, client_id)

    rows = (
        db.query(Payment, Ticket, Loan, User.username)
        .join(Ticket, Ticket.payment_id == Payment.id)
        .join(Loan, Loan.id == Payment.loan_id)
        .outerjoin(User, User.id == Payment.user_id)
        .outerjoin(LoanSurcharge, LoanSurcharge.payment_id == Payment.id)
        .filter(
            Loan.client_id == client_id,
            LoanSurcharge.id.is_(None),
        )
        .order_by(Payment.id.asc())
        .all()
    )

    base = str(request.base_url).rstrip("/")
    per_loan_counter: dict[int, int] = {}
    out: list[PaymentListItem] = []

    for p, t, loan, collector_uname in rows:
        per_loan_counter[loan.id] = per_loan_counter.get(loan.id, 0) + 1
        method_str = p.payment_method.value if hasattr(p.payment_method, "value") else str(p.payment_method or "CASH")
        out.append(
            PaymentListItem(
                id=p.id,
                payment_number=per_loan_counter[loan.id],
                loan_id=p.loan_id,
                client_id=loan.client_id,
                cycle_number=loan.cycle_number,
                schedule_id=p.schedule_id,
                amount_paid=p.amount_paid,
                payment_method=method_str,
                notes=p.notes,
                collector_username=collector_uname,
                paid_at=p.paid_at,
                ticket_number=t.ticket_number,
                pdf_url=f"{base}/api/v1/tickets/{t.ticket_number}/pdf",
            )
        )

    out.reverse()
    return out
