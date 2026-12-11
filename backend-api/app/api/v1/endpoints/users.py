from __future__ import annotations

from fastapi import APIRouter, Depends, HTTPException, status
from pydantic import BaseModel, Field, field_validator
from sqlalchemy import func, or_
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from app.core.dependencies import get_current_user, is_admin, require_admin
from app.core.security import hash_password
from app.database.session import get_db
from app.models.client_assignment import ClientAssignment
from app.models.loan_surcharge import LoanSurcharge
from app.models.payment import Payment
from app.models.user import User, UserRole
from app.schemas.user import UserCreate, UserOut

router = APIRouter(prefix="/users", tags=["users"])


class ResetPasswordRequest(BaseModel):
    new_password: str = Field(..., min_length=8, max_length=128)

    @field_validator("new_password")
    @classmethod
    def validate_password_strength(cls, v: str) -> str:
        return UserCreate.validate_password_strength(v.strip())


class UserUpdateRequest(BaseModel):
    username: str = Field(..., min_length=3, max_length=50)
    email: str = Field(..., min_length=5, max_length=120)


@router.get("", response_model=list[UserOut])
def list_users(
    skip: int = 0,
    limit: int = 200,
    current_user: User = Depends(get_current_user),
    db: Session = Depends(get_db),
):
    limit = max(1, min(limit, 500))
    skip = max(0, skip)

    # Prevención de fuga de datos: un cobrador (USER) solo puede consultar su propio perfil
    if not is_admin(current_user):
        return [current_user]

    return db.query(User).order_by(User.id.asc()).offset(skip).limit(limit).all()


@router.post("", response_model=UserOut, status_code=status.HTTP_201_CREATED)
def create_user(
    payload: UserCreate,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    if payload.role != "USER":
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Solo se permite crear cobradores con rol USER.",
        )

    clean_username = payload.username.strip()
    clean_email = str(payload.email).strip().lower()

    exists = (
        db.query(User)
        .filter(
            or_(
                func.lower(User.username) == clean_username.lower(),
                func.lower(User.email) == clean_email,
            )
        )
        .first()
    )
    if exists:
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="El nombre de usuario o correo electrónico ya está registrado.",
        )

    max_folio = db.query(func.max(User.user_number)).scalar()
    next_folio = (int(max_folio) if max_folio is not None else 0) + 1

    user = User(
        user_number=next_folio,
        username=clean_username,
        email=clean_email,
        password_hash=hash_password(payload.password),
        role=UserRole.USER,
        is_active=True,
        token_version=1,
    )

    db.add(user)
    try:
        db.commit()
    except IntegrityError:
        db.rollback()
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="Conflicto al crear usuario (username, correo o folio duplicado). Intenta de nuevo.",
        )

    db.refresh(user)
    return user


@router.get("/{user_id}", response_model=UserOut)
def get_user(
    user_id: int,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    user = db.query(User).filter(User.id == user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario no encontrado.")
    return user


@router.patch("/{user_id}", response_model=UserOut)
def update_user(
    user_id: int,
    payload: UserUpdateRequest,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    user = db.query(User).filter(User.id == user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario no encontrado.")

    if user.role == UserRole.ADMIN:
        raise HTTPException(status_code=403, detail="No puedes modificar un ADMIN.")

    clean_username = payload.username.strip()
    clean_email = payload.email.strip().lower()
    if "@" not in clean_email or "." not in clean_email.split("@")[-1]:
        raise HTTPException(status_code=422, detail="Ingresa un correo electrónico válido.")

    dup = (
        db.query(User)
        .filter(
            User.id != user_id,
            or_(
                func.lower(User.username) == clean_username.lower(),
                func.lower(User.email) == clean_email,
            ),
        )
        .first()
    )
    if dup:
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="El nombre de usuario o correo electrónico ya pertenece a otro usuario.",
        )

    user.username = clean_username
    user.email = clean_email
    db.commit()
    db.refresh(user)
    return user


@router.patch("/{user_id}/toggle-active", response_model=UserOut)
def toggle_user_active(
    user_id: int,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    user = db.query(User).filter(User.id == user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario no encontrado.")

    if user.role == UserRole.ADMIN:
        raise HTTPException(status_code=403, detail="No puedes modificar un ADMIN.")

    user.is_active = not bool(user.is_active)
    if not user.is_active:
        # Revocar inmediatamente cualquier token activo del cobrador desactivado
        user.token_version = (user.token_version or 1) + 1

    db.commit()
    db.refresh(user)
    return user


@router.delete("/{user_id}")
def delete_user(
    user_id: int,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    user = db.query(User).filter(User.id == user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario no encontrado.")

    if user.role == UserRole.ADMIN:
        raise HTTPException(status_code=403, detail="No puedes eliminar un ADMIN.")

    payments_count = db.query(func.count(Payment.id)).filter(Payment.user_id == user_id).scalar() or 0
    surcharges_count = (
        db.query(func.count(LoanSurcharge.id)).filter(LoanSurcharge.authorized_by == user_id).scalar() or 0
    )
    if payments_count > 0 or surcharges_count > 0:
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail=f"No se puede eliminar: este usuario tiene historial financiero ({payments_count} pagos). Solo puedes desactivarlo.",
        )

    # Limpiar asignaciones de cartera para respetar FK RESTRICT en client_assignments.user_id
    db.query(ClientAssignment).filter(ClientAssignment.user_id == user_id).delete(synchronize_session=False)
    db.delete(user)
    db.commit()
    return {"ok": True, "message": "Usuario eliminado definitivamente."}


@router.post("/{user_id}/reset-password")
def reset_password(
    user_id: int,
    payload: ResetPasswordRequest,
    _: User = Depends(require_admin),
    db: Session = Depends(get_db),
):
    user = db.query(User).filter(User.id == user_id).first()
    if not user:
        raise HTTPException(status_code=404, detail="Usuario no encontrado.")

    if user.role == UserRole.ADMIN:
        raise HTTPException(status_code=403, detail="No puedes resetear contraseña de un ADMIN.")

    user.password_hash = hash_password(payload.new_password)
    user.token_version = (user.token_version or 1) + 1
    db.commit()

    return {
        "ok": True,
        "user_id": user.id,
        "user_number": user.user_number,
        "username": user.username,
        "message": "Contraseña actualizada exitosamente. Las sesiones activas de este usuario han sido cerradas.",
    }
