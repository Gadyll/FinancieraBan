from datetime import datetime, timezone
import os

from fastapi import APIRouter, Depends, HTTPException, Request, status
from sqlalchemy import func
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session, joinedload

from app.core.dependencies import ensure_client_access, get_current_user, is_admin, require_admin
from app.database.session import get_db
from app.models.client import Client
from app.models.client_assignment import ClientAssignment
from app.models.loan import Loan
from app.models.loan_schedule import LoanSchedule, ScheduleStatus
from app.models.loan_surcharge import LoanSurcharge
from app.models.payment import Payment, PaymentMethod
from app.models.ticket import Ticket
from app.models.user import User, UserRole
from app.schemas.client import ClientOut
from app.schemas.loan import LoanCreate, LoanOut, LoanWithScheduleOut, ScheduleOut
from app.schemas.loan_summary import LoanSummaryOut
from app.schemas.surcharge import SurchargeCreate, SurchargeOut
from app.api.v1.endpoints.payments import list_payments_by_loan
from app.services.loan_service import TABLA_TASAS, create_loan_with_schedule
from app.services.payment_service import build_ticket_pdf_payload, generate_ticket_number
from app.services.ticket_pdf import render_ticket_pdf
from app.utils.timezone import local_today

router = APIRouter(prefix="/loans")


@router.get("/rate-table", summary="Tabla de tasas oficial")
def get_rate_table(_user: User = Depends(get_current_user)):
    return [
        {"rate": rate, "factor": str(factor)}
        for rate, factor in sorted(TABLA_TASAS.items(), key=lambda x: float(x[0]))
    ]


@router.get("/my/list", response_model=list[LoanOut])
def my_loans(
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    if current_user.role != UserRole.USER:
        raise HTTPException(status_code=403, detail="Solo USER puede acceder a /loans/my/list.")

    return (
        db.query(Loan)
        .join(ClientAssignment, ClientAssignment.client_id == Loan.client_id)
        .filter(
            ClientAssignment.user_id == current_user.id,
            ClientAssignment.is_active.is_(True),
        )
        .order_by(Loan.id.desc())
        .all()
    )


@router.post("", response_model=LoanOut, status_code=status.HTTP_201_CREATED)
def create_loan(
    data: LoanCreate,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    client = db.query(Client.id).filter(Client.id == data.client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    ensure_client_access(db, current_user, data.client_id)

    try:
        return create_loan_with_schedule(
            db=db,
            client_id=data.client_id,
            cycle_number=data.cycle_number,
            principal_amount=data.principal_amount,
            interest_rate=data.interest_rate,
            payments_count=data.payments_count,
            frequency=data.frequency.value if hasattr(data.frequency, "value") else str(data.frequency),
            start_date=data.start_date,
            payment_amount_override=data.payment_amount_override,
        )
    except ValueError as e:
        raise HTTPException(status_code=400, detail=str(e))
    except IntegrityError:
        raise HTTPException(
            status_code=409,
            detail="Conflicto al registrar el ciclo del préstamo. Intenta nuevamente.",
        )


@router.get("", response_model=list[LoanOut])
def list_loans(
    skip: int = 0,
    limit: int = 500,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    limit = max(1, min(limit, 1000))
    skip = max(0, skip)

    q = db.query(Loan, Client.full_name, Client.client_number).join(Client, Client.id == Loan.client_id)
    if not is_admin(current_user):
        q = q.join(
            ClientAssignment,
            (ClientAssignment.client_id == Loan.client_id)
            & (ClientAssignment.user_id == current_user.id)
            & (ClientAssignment.is_active.is_(True)),
        )

    rows = q.order_by(Loan.id.desc()).offset(skip).limit(limit).all()
    out: list[LoanOut] = []
    for loan, c_name, c_num in rows:
        item = LoanOut.model_validate(loan)
        item.client_name = c_name
        item.client_number = c_num
        out.append(item)
    return out


@router.get("/{loan_id}/full", summary="Detalle consolidado de préstamo + cliente/aval + resumen + pagos + recargos en 1 petición")
def get_loan_full(
    loan_id: int,
    request: Request,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    schedule = (
        db.query(LoanSchedule)
        .filter(LoanSchedule.loan_id == loan_id)
        .order_by(LoanSchedule.installment_number.asc())
        .all()
    )
    loan_out = LoanWithScheduleOut.model_validate(loan)
    loan_out.schedule = [ScheduleOut.model_validate(s) for s in schedule]

    client_obj = (
        db.query(Client)
        .options(joinedload(Client.guarantor))
        .filter(Client.id == loan.client_id)
        .first()
    )
    if client_obj:
        loan_out.client_name = client_obj.full_name
        loan_out.client_number = client_obj.client_number

    summary_out = loan_summary(loan_id=loan_id, db=db, current_user=current_user)
    payments_out = list_payments_by_loan(loan_id=loan_id, request=request, db=db, current_user=current_user)
    surcharges_out = (
        db.query(LoanSurcharge)
        .filter(LoanSurcharge.loan_id == loan_id)
        .order_by(LoanSurcharge.created_at.asc())
        .all()
    )

    return {
        "loan": loan_out,
        "summary": summary_out,
        "client": ClientOut.model_validate(client_obj) if client_obj else None,
        "payments": payments_out,
        "surcharges": [SurchargeOut.model_validate(sc) for sc in surcharges_out],
    }


@router.get("/{loan_id}", response_model=LoanWithScheduleOut)
def get_loan_with_schedule(
    loan_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    schedule = (
        db.query(LoanSchedule)
        .filter(LoanSchedule.loan_id == loan_id)
        .order_by(LoanSchedule.installment_number.asc())
        .all()
    )

    out = LoanWithScheduleOut.model_validate(loan)
    out.schedule = [ScheduleOut.model_validate(s) for s in schedule]
    return out


@router.get("/{loan_id}/schedule", response_model=list[ScheduleOut])
def get_schedule(
    loan_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    return (
        db.query(LoanSchedule)
        .filter(LoanSchedule.loan_id == loan_id)
        .order_by(LoanSchedule.installment_number.asc())
        .all()
    )


@router.get("/{loan_id}/summary", response_model=LoanSummaryOut)
def loan_summary(
    loan_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    # Total pagado del principal (excluye pagos aislados de recargos por mora)
    total_paid = (
        db.query(func.coalesce(func.sum(Payment.amount_paid), 0))
        .outerjoin(LoanSurcharge, LoanSurcharge.payment_id == Payment.id)
        .filter(
            Payment.loan_id == loan_id,
            LoanSurcharge.id.is_(None),
        )
        .scalar()
    )

    remaining_balance = (
        db.query(func.coalesce(func.sum(LoanSchedule.amount_due), 0))
        .filter(
            LoanSchedule.loan_id == loan_id,
            LoanSchedule.status != ScheduleStatus.PAID,
        )
        .scalar()
    )

    next_row = (
        db.query(LoanSchedule)
        .filter(
            LoanSchedule.loan_id == loan_id,
            LoanSchedule.status.in_([ScheduleStatus.PENDING, ScheduleStatus.PARTIAL, ScheduleStatus.LATE]),
        )
        .order_by(LoanSchedule.installment_number.asc())
        .first()
    )

    today = local_today()
    overdue_count = (
        db.query(func.count(LoanSchedule.id))
        .filter(
            LoanSchedule.loan_id == loan_id,
            LoanSchedule.status != ScheduleStatus.PAID,
            LoanSchedule.due_date < today,
        )
        .scalar()
    )

    status_str = loan.status.value if hasattr(loan.status, "value") else str(loan.status)
    freq_str = loan.frequency.value if hasattr(loan.frequency, "value") else str(loan.frequency)
    next_status_str = (
        (next_row.status.value if hasattr(next_row.status, "value") else str(next_row.status))
        if next_row
        else None
    )

    return LoanSummaryOut(
        loan_id=loan.id,
        client_id=loan.client_id,
        cycle_number=loan.cycle_number,
        status=status_str,
        frequency=freq_str,
        payments_count=loan.payments_count,
        total_amount=loan.total_amount,
        total_paid=total_paid,
        remaining_balance=remaining_balance,
        next_installment_number=(next_row.installment_number if next_row else None),
        next_due_date=(next_row.due_date if next_row else None),
        next_amount_due=(next_row.amount_due if next_row else None),
        next_status=next_status_str,
        overdue_count=int(overdue_count or 0),
    )


@router.post(
    "/{loan_id}/surcharge",
    response_model=SurchargeOut,
    status_code=status.HTTP_201_CREATED,
    summary="Autorizar recargo por mora (solo admin)",
)
def create_surcharge(
    loan_id: int,
    data: SurchargeCreate,
    db: Session = Depends(get_db),
    admin=Depends(require_admin),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    status_val = loan.status.value if hasattr(loan.status, "value") else str(loan.status)
    if status_val not in ("ACTIVE", "LATE"):
        raise HTTPException(
            status_code=400,
            detail="Solo se puede agregar un recargo a préstamos activos o vencidos.",
        )

    surcharge = LoanSurcharge(
        loan_id=loan_id,
        authorized_by=admin.id,
        amount=data.amount,
        reason=data.reason.strip() if data.reason else None,
        status="PENDING",
    )
    db.add(surcharge)
    db.commit()
    db.refresh(surcharge)
    return surcharge


@router.get(
    "/{loan_id}/surcharges",
    response_model=list[SurchargeOut],
    summary="Lista de recargos de un préstamo",
)
def list_surcharges(
    loan_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    return (
        db.query(LoanSurcharge)
        .filter(LoanSurcharge.loan_id == loan_id)
        .order_by(LoanSurcharge.created_at.asc())
        .all()
    )


@router.post(
    "/{loan_id}/surcharges/{surcharge_id}/pay",
    response_model=SurchargeOut,
    summary="Liquidar un recargo por mora (no afecta el calendario del préstamo)",
)
def pay_surcharge(
    loan_id: int,
    surcharge_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    loan = db.query(Loan).filter(Loan.id == loan_id).first()
    if not loan:
        raise HTTPException(status_code=404, detail="Préstamo no encontrado.")

    ensure_client_access(db, current_user, loan.client_id)

    surcharge = (
        db.query(LoanSurcharge)
        .filter(LoanSurcharge.id == surcharge_id, LoanSurcharge.loan_id == loan_id)
        .with_for_update()
        .first()
    )
    if not surcharge:
        raise HTTPException(status_code=404, detail="Recargo no encontrado.")

    if surcharge.status == "PAID":
        raise HTTPException(status_code=400, detail="Este recargo ya fue liquidado.")

    generated_by = current_user.role.value if hasattr(current_user.role, "value") else str(current_user.role)

    payment = Payment(
        loan_id=loan_id,
        schedule_id=None,
        user_id=current_user.id,
        amount_paid=surcharge.amount,
        paid_at=datetime.now(timezone.utc),
        payment_method=PaymentMethod.CASH,
        notes=f"Liquidación de recargo por mora. Motivo: {surcharge.reason or 'sin motivo'}",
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

    surcharge.status = "PAID"
    surcharge.payment_id = payment.id

    db.commit()
    db.refresh(surcharge)

    # Generar comprobante PDF del recargo para mantener paridad pago <-> ticket
    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..", "..", ".."))
    client = db.query(Client).filter(Client.id == loan.client_id).first()
    payload = build_ticket_pdf_payload(
        client=client,
        loan=loan,
        amount_paid=surcharge.amount,
        payment_method="CASH",
        applied=[],
    )
    render_ticket_pdf(os.path.join(base_dir, "storage", "tickets", f"{ticket_number}.pdf"), ticket_number, payload)

    return surcharge
