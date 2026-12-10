from __future__ import annotations

from datetime import date
from sqlalchemy import func
from sqlalchemy.orm import Session, aliased

from app.core.dependencies import is_admin
from app.models.client import Client
from app.models.client_assignment import ClientAssignment
from app.models.loan import Loan
from app.models.payment import Payment
from app.models.ticket import Ticket
from app.models.user import User, UserRole
from app.utils.timezone import as_local, as_utc_iso, local_day_utc_bounds


def get_daily_report(db: Session, d: date, current_user: User | None = None) -> dict:
    start, end = local_day_utc_bounds(d)

    if current_user is not None and not is_admin(current_user):
        # Para un cobrador (USER), el resumen diario muestra únicamente su cartera asignada
        row = (
            db.query(
                func.coalesce(func.sum(Payment.amount_paid), 0),
                func.count(Payment.id),
            )
            .join(Loan, Loan.id == Payment.loan_id)
            .join(ClientAssignment, ClientAssignment.client_id == Loan.client_id)
            .filter(
                ClientAssignment.user_id == current_user.id,
                ClientAssignment.is_active.is_(True),
                Payment.paid_at >= start,
                Payment.paid_at <= end,
            )
            .first()
        )
        total_paid = row[0] if row else 0
        payments_count = row[1] if row else 0

        tickets_count = (
            db.query(func.count(Ticket.id))
            .join(Payment, Payment.id == Ticket.payment_id)
            .join(Loan, Loan.id == Payment.loan_id)
            .join(ClientAssignment, ClientAssignment.client_id == Loan.client_id)
            .filter(
                ClientAssignment.user_id == current_user.id,
                ClientAssignment.is_active.is_(True),
                Payment.paid_at >= start,
                Payment.paid_at <= end,
            )
            .scalar()
        ) or 0
    else:
        total_paid = (
            db.query(func.coalesce(func.sum(Payment.amount_paid), 0))
            .filter(Payment.paid_at >= start, Payment.paid_at <= end)
            .scalar()
        ) or 0

        payments_count = (
            db.query(func.count(Payment.id))
            .filter(Payment.paid_at >= start, Payment.paid_at <= end)
            .scalar()
        ) or 0

        tickets_count = (
            db.query(func.count(Ticket.id))
            .join(Payment, Payment.id == Ticket.payment_id)
            .filter(Payment.paid_at >= start, Payment.paid_at <= end)
            .scalar()
        ) or 0

    return {
        "date": d,
        "total_paid": float(total_paid),
        "payments_count": int(payments_count),
        "tickets_count": int(tickets_count),
    }


def get_daily_report_by_user(db: Session, d: date, current_user: User | None = None) -> dict:
    start, end = local_day_utc_bounds(d)

    q_collectors = db.query(User).filter(User.role == UserRole.USER, User.is_active.is_(True))
    if current_user is not None and not is_admin(current_user):
        q_collectors = q_collectors.filter(User.id == current_user.id)

    collectors = q_collectors.order_by(User.username.asc()).all()

    pay_q = (
        db.query(
            ClientAssignment.user_id.label("collector_id"),
            func.coalesce(func.sum(Payment.amount_paid), 0).label("total_paid"),
            func.count(Payment.id).label("payments_count"),
        )
        .join(Loan, Loan.client_id == ClientAssignment.client_id)
        .join(Payment, Payment.loan_id == Loan.id)
        .filter(
            ClientAssignment.is_active.is_(True),
            Payment.paid_at >= start,
            Payment.paid_at <= end,
        )
    )
    if current_user is not None and not is_admin(current_user):
        pay_q = pay_q.filter(ClientAssignment.user_id == current_user.id)

    pay_rows = pay_q.group_by(ClientAssignment.user_id).all()
    pay_map = {
        int(r.collector_id): (float(r.total_paid or 0), int(r.payments_count or 0))
        for r in pay_rows
    }

    ticket_q = (
        db.query(
            ClientAssignment.user_id.label("collector_id"),
            func.count(Ticket.id).label("tickets_count"),
        )
        .join(Loan, Loan.client_id == ClientAssignment.client_id)
        .join(Payment, Payment.loan_id == Loan.id)
        .join(Ticket, Ticket.payment_id == Payment.id)
        .filter(
            ClientAssignment.is_active.is_(True),
            Payment.paid_at >= start,
            Payment.paid_at <= end,
        )
    )
    if current_user is not None and not is_admin(current_user):
        ticket_q = ticket_q.filter(ClientAssignment.user_id == current_user.id)

    ticket_rows = ticket_q.group_by(ClientAssignment.user_id).all()
    tickets_map = {int(r.collector_id): int(r.tickets_count or 0) for r in ticket_rows}

    items = []
    for u in collectors:
        uid = int(u.id)
        total_paid_u, payments_count_u = pay_map.get(uid, (0.0, 0))
        items.append(
            {
                "user_id": uid,
                "username": str(u.username),
                "total_paid": total_paid_u,
                "payments_count": payments_count_u,
                "tickets_count": tickets_map.get(uid, 0),
            }
        )

    items.sort(key=lambda x: x["total_paid"], reverse=True)
    return {"date": d, "items": items}


def get_daily_payments_by_user(db: Session, d: date, user_id: int) -> list[dict]:
    start, end = local_day_utc_bounds(d)
    Registrar = aliased(User)

    rows = (
        db.query(
            Payment.id.label("payment_id"),
            Payment.loan_id.label("loan_id"),
            Payment.amount_paid.label("amount_paid"),
            Payment.payment_method.label("payment_method"),
            Payment.paid_at.label("paid_at"),
            Payment.notes.label("notes"),
            Client.full_name.label("client_name"),
            Client.client_number.label("client_number"),
            Ticket.ticket_number.label("ticket_number"),
            Registrar.username.label("registered_by"),
        )
        .join(Client, Client.id == ClientAssignment.client_id)
        .join(Loan, Loan.client_id == Client.id)
        .join(Payment, Payment.loan_id == Loan.id)
        .outerjoin(Ticket, Ticket.payment_id == Payment.id)
        .outerjoin(Registrar, Registrar.id == Payment.user_id)
        .filter(
            ClientAssignment.user_id == user_id,
            ClientAssignment.is_active.is_(True),
            Payment.paid_at >= start,
            Payment.paid_at <= end,
        )
        .order_by(Payment.paid_at.asc())
        .distinct()
        .all()
    )

    result = []
    for r in rows:
        local_dt = as_local(r.paid_at)
        result.append(
            {
                "payment_id": int(r.payment_id),
                "loan_id": int(r.loan_id) if r.loan_id else None,
                "client_name": str(r.client_name) if r.client_name else "—",
                "client_number": str(r.client_number) if r.client_number else "—",
                "ticket_number": str(r.ticket_number) if r.ticket_number else "—",
                "amount_paid": float(r.amount_paid or 0),
                "payment_method": str(
                    r.payment_method.value
                    if hasattr(r.payment_method, "value")
                    else r.payment_method
                ),
                "paid_at_iso": as_utc_iso(r.paid_at),
                "paid_at": local_dt.strftime("%H:%M") if local_dt else "—",
                "registered_by": str(r.registered_by) if r.registered_by else "—",
                "notes": str(r.notes) if r.notes else None,
            }
        )
    return result


def get_dashboard_consolidated(db: Session, d: date, current_user: User) -> dict:
    """
    Endpoint consolidado para el Dashboard Web (1 sola petición HTTP y 3 consultas SQL masivas,
    eliminando el bucle N+1 de peticiones por cada cobrador).
    """
    start, end = local_day_utc_bounds(d)
    admin_mode = is_admin(current_user)

    daily = get_daily_report(db, d, current_user=current_user)

    q_collectors = db.query(User).filter(User.role == UserRole.USER, User.is_active.is_(True))
    if not admin_mode:
        q_collectors = q_collectors.filter(User.id == current_user.id)
    collectors = q_collectors.order_by(User.username.asc()).all()

    Registrar = aliased(User)
    detail_q = (
        db.query(
            ClientAssignment.user_id.label("collector_id"),
            Payment.id.label("payment_id"),
            Payment.loan_id.label("loan_id"),
            Payment.amount_paid.label("amount_paid"),
            Payment.payment_method.label("payment_method"),
            Payment.paid_at.label("paid_at"),
            Payment.notes.label("notes"),
            Client.full_name.label("client_name"),
            Client.client_number.label("client_number"),
            Ticket.id.label("ticket_id"),
            Ticket.ticket_number.label("ticket_number"),
            Registrar.username.label("registered_by"),
        )
        .join(Client, Client.id == ClientAssignment.client_id)
        .join(Loan, Loan.client_id == Client.id)
        .join(Payment, Payment.loan_id == Loan.id)
        .outerjoin(Ticket, Ticket.payment_id == Payment.id)
        .outerjoin(Registrar, Registrar.id == Payment.user_id)
        .filter(
            ClientAssignment.is_active.is_(True),
            Payment.paid_at >= start,
            Payment.paid_at <= end,
        )
    )
    if not admin_mode:
        detail_q = detail_q.filter(ClientAssignment.user_id == current_user.id)

    rows = detail_q.order_by(Payment.paid_at.asc()).all()

    by_collector: dict[int, list[dict]] = {}
    totals_map: dict[int, float] = {}
    tickets_map: dict[int, int] = {}
    seen_per_collector: dict[int, set[int]] = {}

    for r in rows:
        cid = int(r.collector_id)
        pid = int(r.payment_id)
        seen = seen_per_collector.setdefault(cid, set())
        if pid in seen:
            continue
        seen.add(pid)

        amt = float(r.amount_paid or 0)
        totals_map[cid] = totals_map.get(cid, 0.0) + amt
        if r.ticket_id is not None:
            tickets_map[cid] = tickets_map.get(cid, 0) + 1

        local_dt = as_local(r.paid_at)
        by_collector.setdefault(cid, []).append(
            {
                "payment_id": pid,
                "loan_id": int(r.loan_id) if r.loan_id else None,
                "client_name": str(r.client_name) if r.client_name else "—",
                "client_number": str(r.client_number) if r.client_number else "—",
                "ticket_number": str(r.ticket_number) if r.ticket_number else "—",
                "amount_paid": amt,
                "payment_method": str(
                    r.payment_method.value
                    if hasattr(r.payment_method, "value")
                    else r.payment_method
                ),
                "paid_at_iso": as_utc_iso(r.paid_at),
                "paid_at": local_dt.strftime("%H:%M") if local_dt else "—",
                "registered_by": str(r.registered_by) if r.registered_by else "—",
                "notes": str(r.notes) if r.notes else None,
            }
        )

    items = []
    for u in collectors:
        uid = int(u.id)
        details = by_collector.get(uid, [])
        items.append(
            {
                "user_id": uid,
                "username": str(u.username),
                "total_paid": round(totals_map.get(uid, 0.0), 2),
                "payments_count": len(details),
                "tickets_count": tickets_map.get(uid, 0),
                "payments_detail": details,
            }
        )

    items.sort(key=lambda x: x["total_paid"], reverse=True)

    return {
        "date": d,
        "daily": daily,
        "active_collectors": len(collectors),
        "items": items,
    }

