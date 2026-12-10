from __future__ import annotations

import re
from fastapi import APIRouter, Depends, HTTPException, status
from pydantic import BaseModel, Field
from sqlalchemy import func
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session, joinedload

from app.core.dependencies import ensure_client_access, get_current_user, is_admin, require_admin
from app.database.session import get_db
from app.models.client import Client
from app.models.client_assignment import ClientAssignment
from app.models.guarantor import Guarantor
from app.models.loan import Loan, LoanStatus
from app.models.loan_schedule import LoanSchedule, ScheduleStatus
from app.models.loan_surcharge import LoanSurcharge
from app.models.payment import Payment
from app.models.user import User, UserRole
from app.schemas.client import ClientCreate, ClientOut, ClientOutAdmin, ClientUpdate
from app.schemas.client_dashboard import ClientDashboardOut, ClientLoanDashboardItem
from app.schemas.loan import LoanOut
from app.schemas.loan_summary import LoanSummaryOut
from app.schemas.user import UserOut
from app.utils.timezone import local_today

router = APIRouter(prefix="/clients", tags=["clients"])


class AssignClientRequest(BaseModel):
    user_id: int = Field(..., gt=0)


def generate_next_client_number(db: Session) -> str:
    last_clients = db.query(Client.client_number).order_by(Client.id.desc()).limit(500).all()

    max_num = 0
    pattern = re.compile(r"^(?:Cliente|C)(\d+)$", re.IGNORECASE)

    for (client_number,) in last_clients:
        if not client_number:
            continue
        match = pattern.match(client_number.strip())
        if match:
            max_num = max(max_num, int(match.group(1)))

    return f"Cliente{max_num + 1:05d}"


@router.post("", response_model=ClientOut, status_code=status.HTTP_201_CREATED)
def create_client(
    data: ClientCreate,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    nombre_normalizado = data.full_name.strip().upper()
    duplicado = (
        db.query(Client)
        .filter(func.upper(func.trim(Client.full_name)) == nombre_normalizado)
        .first()
    )
    if duplicado:
        raise HTTPException(
            status_code=400,
            detail=(
                f"Ya existe un cliente con el nombre completo '{data.full_name.strip()}' "
                f"(No. {duplicado.client_number})."
            ),
        )

    client_number = generate_next_client_number(db)

    client = Client(
        client_number=client_number,
        full_name=data.full_name.strip(),
        phone=data.phone,
        address=data.address.strip(),
        marital_status=data.marital_status,
        spouse_full_name=data.spouse_full_name.strip() if data.spouse_full_name else None,
        birth_date=data.birth_date,
        occupation=data.occupation.strip() if data.occupation else None,
        monthly_income=data.monthly_income,
    )

    try:
        db.add(client)
        db.flush()

        guarantor = Guarantor(
            client_id=client.id,
            full_name=data.guarantor_full_name.strip(),
            address=data.guarantor_address.strip(),
            phone=data.guarantor_phone,
            marital_status=data.guarantor_marital_status,
        )
        db.add(guarantor)

        # Auto-asignación atómica en la misma transacción si lo crea un cobrador (USER)
        if not is_admin(current_user):
            assignment = ClientAssignment(
                client_id=client.id,
                user_id=current_user.id,
                is_active=True,
            )
            db.add(assignment)

        db.commit()
    except IntegrityError:
        db.rollback()
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="Conflicto al generar el folio del cliente. Intenta registrar nuevamente.",
        )

    db.refresh(client)
    # Cargar explícitamente el aval asociado para que la respuesta siempre incluya guarantor completo
    _ = client.guarantor
    return client


@router.get("/overview", summary="Payload consolidado de Clientes + Cobradores en 1 petición")
def clients_overview(
    skip: int = 0,
    limit: int = 1000,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    clients_data = list_clients(skip=skip, limit=limit, db=db, current_user=current_user)
    if is_admin(current_user):
        collectors = (
            db.query(User)
            .filter(User.role == UserRole.USER, User.is_active.is_(True))
            .order_by(User.username.asc())
            .all()
        )
    else:
        collectors = [current_user]

    return {
        "clients": clients_data,
        "collectors": [UserOut.model_validate(u) for u in collectors],
    }


@router.get("/lookup", summary="Catálogo ligero para buscador predictivo de préstamos")
def clients_lookup(
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    q = db.query(
        Client.id,
        Client.client_number,
        Client.full_name,
        Client.phone,
        Client.occupation,
    )
    if not is_admin(current_user):
        q = q.join(
            ClientAssignment,
            (ClientAssignment.client_id == Client.id)
            & (ClientAssignment.user_id == current_user.id)
            & (ClientAssignment.is_active.is_(True)),
        )

    rows = q.order_by(Client.full_name.asc()).limit(2000).all()
    if not rows:
        return []

    client_ids = [int(r.id) for r in rows]
    active_client_ids = {
        int(cid)
        for (cid,) in db.query(Loan.client_id)
        .filter(
            Loan.client_id.in_(client_ids),
            Loan.status.in_([LoanStatus.ACTIVE, LoanStatus.LATE]),
        )
        .distinct()
        .all()
    }

    return [
        {
            "id": int(r.id),
            "client_number": r.client_number,
            "full_name": r.full_name,
            "phone": r.phone or "",
            "occupation": r.occupation or "",
            "has_active_loan": int(r.id) in active_client_ids,
        }
        for r in rows
    ]


@router.get("", response_model=list[ClientOutAdmin])
def list_clients(
    skip: int = 0,
    limit: int = 1000,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    """
    Lista clientes optimizada sin N+1 (5 consultas masivas en lugar de 5 por cliente).
    - ADMIN: ve toda la cartera.
    - USER: ve únicamente sus clientes con asignación activa.
    """
    limit = max(1, min(limit, 1000))
    skip = max(0, skip)

    q = db.query(Client).options(joinedload(Client.guarantor))
    if not is_admin(current_user):
        q = q.join(
            ClientAssignment,
            (ClientAssignment.client_id == Client.id)
            & (ClientAssignment.user_id == current_user.id)
            & (ClientAssignment.is_active.is_(True)),
        )

    clients = q.order_by(Client.id.desc()).offset(skip).limit(limit).all()
    if not clients:
        return []

    client_ids = [c.id for c in clients]

    # 1) Asignaciones activas + usuario cobrador en una sola consulta
    assign_rows = (
        db.query(ClientAssignment.client_id, User.id, User.username)
        .join(User, User.id == ClientAssignment.user_id)
        .filter(
            ClientAssignment.client_id.in_(client_ids),
            ClientAssignment.is_active.is_(True),
        )
        .all()
    )
    assign_map: dict[int, tuple[int, str]] = {
        int(cid): (int(uid), str(uname)) for cid, uid, uname in assign_rows
    }

    # 2) Préstamos activos o vencidos (ACTIVE o LATE) más recientes por cliente
    active_loans = (
        db.query(Loan)
        .filter(
            Loan.client_id.in_(client_ids),
            Loan.status.in_([LoanStatus.ACTIVE, LoanStatus.LATE]),
        )
        .order_by(Loan.id.asc())
        .all()
    )
    # Al iterar en orden ascendente, el último sobrescribe quedando el Loan más reciente por client_id
    loan_by_client: dict[int, Loan] = {int(l.client_id): l for l in active_loans}

    overdue_by_loan: dict[int, int] = {}
    next_due_by_loan: dict[int, object] = {}

    if loan_by_client:
        active_loan_ids = [l.id for l in loan_by_client.values()]
        today = local_today()

        # 3) Conteo de cuotas vencidas agrupado por préstamo
        overdue_rows = (
            db.query(LoanSchedule.loan_id, func.count(LoanSchedule.id))
            .filter(
                LoanSchedule.loan_id.in_(active_loan_ids),
                LoanSchedule.status != ScheduleStatus.PAID,
                LoanSchedule.due_date < today,
            )
            .group_by(LoanSchedule.loan_id)
            .all()
        )
        overdue_by_loan = {int(lid): int(cnt or 0) for lid, cnt in overdue_rows}

        # 4) Próxima fecha de pago pendiente por préstamo (mínima cuota no pagada)
        next_rows = (
            db.query(LoanSchedule.loan_id, func.min(LoanSchedule.due_date))
            .filter(
                LoanSchedule.loan_id.in_(active_loan_ids),
                LoanSchedule.status != ScheduleStatus.PAID,
            )
            .group_by(LoanSchedule.loan_id)
            .all()
        )
        next_due_by_loan = {int(lid): nd for lid, nd in next_rows}

    result: list[ClientOutAdmin] = []
    for c in clients:
        assigned_info = assign_map.get(c.id)
        loan = loan_by_client.get(c.id)

        loan_status = "SIN_PRESTAMO"
        overdue_count = 0
        next_due_date = None

        if loan:
            overdue_count = overdue_by_loan.get(loan.id, 0)
            next_due_date = next_due_by_loan.get(loan.id)
            loan_St_val = loan.status.value if hasattr(loan.status, "value") else str(loan.status)
            loan_status = "ATRASADO" if (overdue_count > 0 or loan_St_val == "LATE") else "AL_CORRIENTE"

        item = ClientOutAdmin.model_validate(c)
        item.assigned_user_id = assigned_info[0] if assigned_info else None
        item.assigned_username = assigned_info[1] if assigned_info else None
        item.loan_status = loan_status
        item.overdue_count = overdue_count
        item.next_due_date = next_due_date
        result.append(item)

    return result


@router.patch("/{client_id}", response_model=ClientOut)
def update_client(
    client_id: int,
    data: ClientUpdate,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    client = db.query(Client).options(joinedload(Client.guarantor)).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    ensure_client_access(db, current_user, client_id)

    if data.full_name is not None:
        new_name = data.full_name.strip()
        dup = (
            db.query(Client)
            .filter(
                Client.id != client_id,
                func.upper(func.trim(Client.full_name)) == new_name.upper(),
            )
            .first()
        )
        if dup:
            raise HTTPException(
                status_code=400,
                detail=f"Ya existe otro cliente con el nombre '{new_name}' (No. {dup.client_number}).",
            )
        client.full_name = new_name

    if data.phone is not None:
        client.phone = data.phone
    if data.address is not None:
        client.address = data.address.strip()
    if data.marital_status is not None:
        client.marital_status = data.marital_status
    if data.spouse_full_name is not None:
        client.spouse_full_name = data.spouse_full_name.strip() if data.spouse_full_name else None
    if data.birth_date is not None:
        client.birth_date = data.birth_date
    if data.occupation is not None:
        client.occupation = data.occupation.strip() if data.occupation else None
    if data.monthly_income is not None:
        client.monthly_income = data.monthly_income

    guarantor = client.guarantor or db.query(Guarantor).filter(Guarantor.client_id == client_id).first()
    has_g_updates = any(
        v is not None
        for v in (
            data.guarantor_full_name,
            data.guarantor_address,
            data.guarantor_phone,
            data.guarantor_marital_status,
        )
    )
    if guarantor:
        if data.guarantor_full_name is not None:
            guarantor.full_name = data.guarantor_full_name.strip()
        if data.guarantor_address is not None:
            guarantor.address = data.guarantor_address.strip()
        if data.guarantor_phone is not None:
            guarantor.phone = data.guarantor_phone
        if data.guarantor_marital_status is not None:
            guarantor.marital_status = data.guarantor_marital_status
    elif has_g_updates and data.guarantor_full_name:
        guarantor = Guarantor(
            client_id=client_id,
            full_name=data.guarantor_full_name.strip(),
            address=data.guarantor_address.strip() if data.guarantor_address else None,
            phone=data.guarantor_phone,
            marital_status=data.guarantor_marital_status,
        )
        db.add(guarantor)

    db.commit()
    db.refresh(client)
    # Cargar explícitamente el aval asociado para que la respuesta siempre incluya guarantor completo
    _ = client.guarantor
    return client


@router.delete("/{client_id}", status_code=status.HTTP_204_NO_CONTENT)
def delete_client(
    client_id: int,
    db: Session = Depends(get_db),
    _admin=Depends(require_admin),
):
    client = db.query(Client).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    has_loans = db.query(Loan.id).filter(Loan.client_id == client_id).first()
    if has_loans:
        raise HTTPException(
            status_code=409,
            detail="No se puede eliminar: el cliente tiene préstamos registrados. Solo puedes editar sus datos.",
        )

    db.query(Guarantor).filter(Guarantor.client_id == client_id).delete(synchronize_session=False)
    db.query(ClientAssignment).filter(ClientAssignment.client_id == client_id).delete(synchronize_session=False)
    db.delete(client)
    db.commit()
    return None


@router.post("/{client_id}/assign")
def assign_client(
    client_id: int,
    payload: AssignClientRequest,
    db: Session = Depends(get_db),
    _admin=Depends(require_admin),
):
    client = db.query(Client).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    user = db.query(User).filter(User.id == payload.user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario cobrador no encontrado.")

    if user.role != UserRole.USER:
        raise HTTPException(status_code=400, detail="Solo se puede asignar a cobradores con rol USER.")

    if not user.is_active:
        raise HTTPException(status_code=400, detail="No se puede asignar a un cobrador inactivo.")

    db.query(ClientAssignment).filter(
        ClientAssignment.client_id == client_id,
        ClientAssignment.is_active.is_(True),
    ).update({"is_active": False}, synchronize_session=False)

    existing = (
        db.query(ClientAssignment)
        .filter(
            ClientAssignment.client_id == client_id,
            ClientAssignment.user_id == payload.user_id,
        )
        .first()
    )

    if existing:
        existing.is_active = True
        db.commit()
        return {"ok": True, "message": "Asignación reactivada."}

    assignment = ClientAssignment(
        client_id=client_id,
        user_id=payload.user_id,
        is_active=True,
    )
    db.add(assignment)
    db.commit()

    return {"ok": True, "message": "Cliente asignado correctamente."}


@router.get("/my", response_model=list[ClientOut])
def my_clients(
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    if current_user.role != UserRole.USER:
        raise HTTPException(status_code=403, detail="Solo cobradores (USER) pueden acceder a /clients/my.")

    return (
        db.query(Client)
        .options(joinedload(Client.guarantor))
        .join(ClientAssignment, ClientAssignment.client_id == Client.id)
        .filter(
            ClientAssignment.user_id == current_user.id,
            ClientAssignment.is_active.is_(True),
        )
        .order_by(Client.id.desc())
        .all()
    )


@router.get("/{client_id}/loans", response_model=list[LoanOut])
def get_client_loans(
    client_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    client = db.query(Client.id).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    ensure_client_access(db, current_user, client_id)

    return db.query(Loan).filter(Loan.client_id == client_id).order_by(Loan.id.desc()).all()


@router.get("/{client_id}/dashboard", response_model=ClientDashboardOut)
def client_dashboard(
    client_id: int,
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    client = db.query(Client).options(joinedload(Client.guarantor)).filter(Client.id == client_id).first()
    if not client:
        raise HTTPException(status_code=404, detail="Cliente no encontrado.")

    ensure_client_access(db, current_user, client_id)

    if client.guarantor is None:
        guarantor_row = db.query(Guarantor).filter(Guarantor.client_id == client_id).first()
        if guarantor_row is not None:
            client.guarantor = guarantor_row

    client_out = ClientOut.model_validate(client)

    loans = db.query(Loan).filter(Loan.client_id == client_id).order_by(Loan.id.desc()).all()
    if not loans:
        return ClientDashboardOut(client=client_out, loans=[])

    loan_ids = [l.id for l in loans]

    # Pagos del principal (excluyendo pagos aislados de recargos por mora)
    paid_rows = (
        db.query(Payment.loan_id, func.coalesce(func.sum(Payment.amount_paid), 0))
        .outerjoin(LoanSurcharge, LoanSurcharge.payment_id == Payment.id)
        .filter(
            Payment.loan_id.in_(loan_ids),
            LoanSurcharge.id.is_(None),
        )
        .group_by(Payment.loan_id)
        .all()
    )
    paid_map = {int(lid): total for lid, total in paid_rows}

    rem_rows = (
        db.query(LoanSchedule.loan_id, func.coalesce(func.sum(LoanSchedule.amount_due), 0))
        .filter(
            LoanSchedule.loan_id.in_(loan_ids),
            LoanSchedule.status != ScheduleStatus.PAID,
        )
        .group_by(LoanSchedule.loan_id)
        .all()
    )
    rem_map = {int(lid): total for lid, total in rem_rows}

    today = local_today()
    overdue_rows = (
        db.query(LoanSchedule.loan_id, func.count(LoanSchedule.id))
        .filter(
            LoanSchedule.loan_id.in_(loan_ids),
            LoanSchedule.status != ScheduleStatus.PAID,
            LoanSchedule.due_date < today,
        )
        .group_by(LoanSchedule.loan_id)
        .all()
    )
    overdue_map = {int(lid): int(cnt or 0) for lid, cnt in overdue_rows}

    # Cargar próximas cuotas pendientes de todos los préstamos del cliente en 1 sola consulta (sin N+1)
    unpaid_schedules = (
        db.query(LoanSchedule)
        .filter(
            LoanSchedule.loan_id.in_(loan_ids),
            LoanSchedule.status.in_([ScheduleStatus.PENDING, ScheduleStatus.PARTIAL, ScheduleStatus.LATE]),
        )
        .order_by(LoanSchedule.loan_id.asc(), LoanSchedule.installment_number.asc())
        .all()
    )
    next_by_loan: dict[int, LoanSchedule] = {}
    for s in unpaid_schedules:
        if s.loan_id not in next_by_loan:
            next_by_loan[s.loan_id] = s

    dashboard_items: list[ClientLoanDashboardItem] = []

    for loan in loans:
        next_row = next_by_loan.get(loan.id)

        status_str = loan.status.value if hasattr(loan.status, "value") else str(loan.status)
        freq_str = loan.frequency.value if hasattr(loan.frequency, "value") else str(loan.frequency)
        next_status_str = (
            (next_row.status.value if hasattr(next_row.status, "value") else str(next_row.status))
            if next_row
            else None
        )

        summary = LoanSummaryOut(
            loan_id=loan.id,
            client_id=loan.client_id,
            cycle_number=loan.cycle_number,
            status=status_str,
            frequency=freq_str,
            payments_count=loan.payments_count,
            total_amount=loan.total_amount,
            total_paid=paid_map.get(loan.id, 0),
            remaining_balance=rem_map.get(loan.id, 0),
            next_installment_number=(next_row.installment_number if next_row else None),
            next_due_date=(next_row.due_date if next_row else None),
            next_amount_due=(next_row.amount_due if next_row else None),
            next_status=next_status_str,
            overdue_count=overdue_map.get(loan.id, 0),
        )

        dashboard_items.append(ClientLoanDashboardItem(loan=LoanOut.model_validate(loan), summary=summary))

    return ClientDashboardOut(client=client_out, loans=dashboard_items)
