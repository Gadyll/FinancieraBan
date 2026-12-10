from typing import Union
from fastapi import APIRouter, Depends, HTTPException, status
from pydantic import BaseModel, Field
from sqlalchemy.orm import Session

from app.core.dependencies import get_current_user, require_admin
from app.core.rate_limit import (
    login_rate_limiter,
    otp_resend_rate_limiter,
    otp_verify_rate_limiter,
)
from app.core.security import decode_refresh_token, get_subject
from app.database.session import get_db
from app.models.user import User
from app.schemas.auth import (
    LoginRequest,
    OTPRequiredResponse,
    OTPVerifyRequest,
    RefreshRequest,
    TokenResponse,
)
from app.services.auth_service import authenticate_user, generate_tokens_for_user
from app.services.email_service import send_otp_email
from app.services.otp_service import (
    OTPResult,
    generate_otp,
    is_device_trusted,
    trust_device,
    verify_otp,
)

router = APIRouter(prefix="/auth", tags=["auth"])


class WebLoginRequest(BaseModel):
    username: str = Field(..., min_length=1, max_length=50)
    password: str = Field(..., min_length=1, max_length=128)


def _perform_web_login(data: WebLoginRequest, db: Session) -> TokenResponse:
    user = authenticate_user(db, data.username.strip(), data.password)
    if not user:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Credenciales inválidas.",
        )

    tokens = generate_tokens_for_user(user, db=db)
    return TokenResponse(**tokens)


@router.post(
    "/web-login",
    response_model=TokenResponse,
    dependencies=[Depends(login_rate_limiter)],
)
def web_login(data: WebLoginRequest, db: Session = Depends(get_db)):
    return _perform_web_login(data, db)


@router.post(
    "/admin-login",
    response_model=TokenResponse,
    dependencies=[Depends(login_rate_limiter)],
)
def admin_login(data: WebLoginRequest, db: Session = Depends(get_db)):
    return _perform_web_login(data, db)


def _mask_email(email: str) -> str:
    if not email or "@" not in email:
        return "tu correo registrado"
    local, domain = email.split("@", 1)
    masked_local = (local[0] + "***") if len(local) <= 2 else (local[:2] + "***")
    return f"{masked_local}@{domain}"


@router.post(
    "/login",
    response_model=Union[TokenResponse, OTPRequiredResponse],
    dependencies=[Depends(login_rate_limiter)],
)
def login(data: LoginRequest, db: Session = Depends(get_db)):
    user = authenticate_user(db, data.username.strip(), data.password)
    if not user:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Credenciales inválidas. Verifica usuario y contraseña.",
        )

    if is_device_trusted(db, user.id, data.device_id):
        tokens = generate_tokens_for_user(user, db=db)
        return TokenResponse(**tokens, otp_required=False)

    if not user.email:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Tu cuenta no tiene un correo registrado. Contacta al administrador para asignar uno.",
        )

    code = generate_otp(db, user.id, data.device_id)
    send_otp_email(to_email=user.email, username=user.username, code=code)

    return OTPRequiredResponse(
        otp_required=True,
        message="Se envió un código de verificación a tu correo registrado.",
        masked_email=_mask_email(user.email),
    )


@router.post(
    "/verify-otp",
    response_model=TokenResponse,
    dependencies=[Depends(otp_verify_rate_limiter)],
)
def verify_otp_endpoint(data: OTPVerifyRequest, db: Session = Depends(get_db)):
    user = db.query(User).filter(User.username == data.username.strip()).first()
    if not user or not user.is_active:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Usuario inválido.",
        )

    result = verify_otp(db, user.id, data.device_id, data.otp_code)

    if result == OTPResult.OK:
        trust_device(db, user.id, data.device_id, data.device_name)
        tokens = generate_tokens_for_user(user, db=db)
        return TokenResponse(**tokens, otp_required=False)
    if result == OTPResult.EXPIRED:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="El código ha expirado. Solicita uno nuevo.",
        )
    if result == OTPResult.MAX_ATTEMPTS:
        raise HTTPException(
            status_code=status.HTTP_429_TOO_MANY_REQUESTS,
            detail="Demasiados intentos incorrectos. Solicita un nuevo código.",
        )
    if result == OTPResult.NOT_FOUND:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="No hay un código de verificación activo. Solicita uno nuevo.",
        )

    raise HTTPException(
        status_code=status.HTTP_400_BAD_REQUEST,
        detail="Código incorrecto. Verifica e intenta de nuevo.",
    )


@router.post(
    "/resend-otp",
    dependencies=[Depends(otp_resend_rate_limiter)],
)
def resend_otp(data: LoginRequest, db: Session = Depends(get_db)):
    user = authenticate_user(db, data.username.strip(), data.password)
    if not user:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Credenciales inválidas.",
        )

    if not user.email:
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Tu cuenta no tiene un correo registrado.",
        )

    if is_device_trusted(db, user.id, data.device_id):
        raise HTTPException(
            status_code=status.HTTP_409_CONFLICT,
            detail="Este dispositivo ya está verificado.",
        )

    code = generate_otp(db, user.id, data.device_id)
    send_otp_email(to_email=user.email, username=user.username, code=code)

    return {
        "message": "Se envió un nuevo código de verificación.",
        "masked_email": _mask_email(user.email),
    }


@router.post("/refresh", response_model=TokenResponse)
def refresh(data: RefreshRequest, db: Session = Depends(get_db)):
    try:
        payload = decode_refresh_token(data.refresh_token)
        user_id = int(get_subject(payload))
    except Exception:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Refresh token inválido o expirado.",
        )

    user = db.query(User).filter(User.id == user_id).first()
    if not user or not user.is_active:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Usuario inválido o inactivo.",
        )

    token_version_in_jwt = payload.get("tv")
    try:
        tv_int = int(token_version_in_jwt) if token_version_in_jwt is not None else None
    except (TypeError, ValueError):
        tv_int = None

    if tv_int is None or tv_int != int(user.token_version or 1):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Sesión expirada o iniciada en otro dispositivo.",
        )

    return TokenResponse(**generate_tokens_for_user(user, db=None))


@router.get("/me")
def me(current_user: User = Depends(get_current_user)):
    return {
        "id": current_user.id,
        "user_number": current_user.user_number,
        "username": current_user.username,
        "email": current_user.email,
        "role": current_user.role.value if hasattr(current_user.role, "value") else str(current_user.role),
        "is_active": current_user.is_active,
    }


@router.get("/admin-check")
def admin_check(current_user: User = Depends(require_admin)):
    return {"ok": True, "message": "Eres ADMIN"}
