from datetime import date
from fastapi import APIRouter, Depends, HTTPException, Query
from sqlalchemy.orm import Session

from app.core.dependencies import get_current_user, is_admin
from app.database.session import get_db
from app.models.user import User
from app.services.report_service import (
    get_daily_payments_by_user,
    get_daily_report,
    get_daily_report_by_user,
    get_dashboard_consolidated,
)

router = APIRouter(prefix="/reports", tags=["reports"])


def _resolve_date(date_param: date | None, d_param: date | None) -> date:
    report_date = date_param or d_param
    if report_date is None:
        raise HTTPException(status_code=422, detail="Falta query param: date")
    return report_date


@router.get("/dashboard", summary="Payload consolidado del Dashboard en una sola petición")
def dashboard_report(
    date: date | None = Query(default=None, description="Fecha (YYYY-MM-DD)"),
    d: date | None = Query(default=None, description="Alias legacy de date"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    report_date = _resolve_date(date, d)
    return get_dashboard_consolidated(db, report_date, current_user=current_user)


@router.get("/daily")
def daily_report(
    date: date | None = Query(default=None, description="Fecha (YYYY-MM-DD)"),
    d: date | None = Query(default=None, description="Alias legacy de date"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    report_date = _resolve_date(date, d)
    return get_daily_report(db, report_date, current_user=current_user)


@router.get("/daily/by-user")
def daily_by_user_report(
    date: date | None = Query(default=None, description="Fecha (YYYY-MM-DD)"),
    d: date | None = Query(default=None, description="Alias legacy de date"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    report_date = _resolve_date(date, d)
    return get_daily_report_by_user(db, report_date, current_user=current_user)


@router.get("/daily/by-user/detail", summary="Detalle de pagos de un cobrador en un día")
def daily_by_user_detail(
    date: date | None = Query(default=None, description="Fecha (YYYY-MM-DD)"),
    d: date | None = Query(default=None, description="Alias legacy"),
    user_id: int = Query(..., description="ID del cobrador"),
    db: Session = Depends(get_db),
    current_user: User = Depends(get_current_user),
):
    if not is_admin(current_user) and user_id != current_user.id:
        raise HTTPException(
            status_code=403,
            detail="No tienes permisos para consultar el detalle de cobros de otro usuario.",
        )

    report_date = _resolve_date(date, d)
    return get_daily_payments_by_user(db, report_date, user_id)
