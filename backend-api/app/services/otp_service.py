from __future__ import annotations

import hmac
import secrets
from datetime import datetime, timedelta, timezone
from sqlalchemy.orm import Session

from app.core.config import settings
from app.models.otp_code import OtpCode
from app.models.trusted_device import TrustedDevice


def _generate_code() -> str:
    """Genera un código OTP criptográficamente seguro de 6 dígitos."""
    return f"{secrets.randbelow(1_000_000):06d}"


def _utcnow() -> datetime:
    return datetime.now(timezone.utc)


def is_device_trusted(db: Session, user_id: int, device_id: str) -> bool:
    record = (
        db.query(TrustedDevice.id)
        .filter(
            TrustedDevice.user_id == user_id,
            TrustedDevice.device_id == device_id,
        )
        .first()
    )
    return record is not None


def trust_device(db: Session, user_id: int, device_id: str, device_name: str | None = None) -> TrustedDevice:
    existing = (
        db.query(TrustedDevice)
        .filter(
            TrustedDevice.user_id == user_id,
            TrustedDevice.device_id == device_id,
        )
        .first()
    )
    if existing:
        return existing

    trusted = TrustedDevice(
        user_id=user_id,
        device_id=device_id,
        device_name=device_name,
    )
    db.add(trusted)
    db.commit()
    db.refresh(trusted)
    return trusted


def generate_otp(db: Session, user_id: int, device_id: str) -> str:
    db.query(OtpCode).filter(
        OtpCode.user_id == user_id,
        OtpCode.device_id == device_id,
        OtpCode.used.is_(False),
    ).update({"used": True})

    code = _generate_code()
    expires_at = _utcnow() + timedelta(minutes=settings.OTP_EXPIRE_MINUTES)

    otp = OtpCode(
        user_id=user_id,
        device_id=device_id,
        code=code,
        attempts=0,
        used=False,
        expires_at=expires_at,
    )
    db.add(otp)
    db.commit()
    db.refresh(otp)
    return code


class OTPResult:
    OK = "ok"
    INVALID = "invalid"
    EXPIRED = "expired"
    MAX_ATTEMPTS = "max_attempts"
    NOT_FOUND = "not_found"


def verify_otp(db: Session, user_id: int, device_id: str, code: str) -> str:
    now = _utcnow()

    otp = (
        db.query(OtpCode)
        .filter(
            OtpCode.user_id == user_id,
            OtpCode.device_id == device_id,
            OtpCode.used.is_(False),
        )
        .order_by(OtpCode.id.desc())
        .first()
    )

    if not otp:
        return OTPResult.NOT_FOUND

    expires_at = otp.expires_at
    if expires_at.tzinfo is None:
        expires_at = expires_at.replace(tzinfo=timezone.utc)

    if now > expires_at:
        otp.used = True
        db.commit()
        return OTPResult.EXPIRED

    if otp.attempts >= settings.OTP_MAX_ATTEMPTS:
        otp.used = True
        db.commit()
        return OTPResult.MAX_ATTEMPTS

    otp.attempts += 1

    candidate = (code or "").strip()
    if not hmac.compare_digest(str(otp.code), candidate):
        if otp.attempts >= settings.OTP_MAX_ATTEMPTS:
            otp.used = True
        db.commit()
        return OTPResult.INVALID

    otp.used = True
    db.commit()
    return OTPResult.OK
