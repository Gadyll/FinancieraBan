from __future__ import annotations

from datetime import date, datetime, time, timedelta, timezone, tzinfo
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from app.core.config import settings


def get_app_tz() -> tzinfo:
    """
    Devuelve la zona horaria operativa del negocio (ej. America/Mexico_City).
    En Linux/VPS usa IANA ZoneInfo nativo; en entornos Windows sin paquete tzdata
    cae de forma segura al offset configurado (UTC-6 para Ciudad de México).
    """
    try:
        return ZoneInfo(settings.APP_TIMEZONE)
    except (ZoneInfoNotFoundError, KeyError):
        return timezone(timedelta(hours=settings.APP_UTC_OFFSET_HOURS))


def utc_now() -> datetime:
    return datetime.now(timezone.utc)


def local_now() -> datetime:
    return datetime.now(get_app_tz())


def local_today() -> date:
    """Fecha actual en la zona horaria del negocio (para cálculo exacto de vencimientos)."""
    return local_now().date()


def as_utc_iso(dt: datetime | None) -> str | None:
    """Normaliza cualquier datetime (naive UTC de MySQL o aware) a ISO-8601 con +00:00."""
    if dt is None:
        return None
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    else:
        dt = dt.astimezone(timezone.utc)
    return dt.isoformat()


def as_local(dt: datetime | None) -> datetime | None:
    """Convierte un datetime UTC (naive o aware) a la zona horaria operativa local."""
    if dt is None:
        return None
    if dt.tzinfo is None:
        dt = dt.replace(tzinfo=timezone.utc)
    return dt.astimezone(get_app_tz())


def local_day_utc_bounds(d: date) -> tuple[datetime, datetime]:
    """
    Convierte un día operativo local [00:00:00, 23:59:59.999999] a límites UTC
    para filtrar columnas UTC (paid_at, created_at) sin desfase nocturno.
    """
    tz = get_app_tz()
    start_local = datetime.combine(d, time.min, tzinfo=tz)
    end_local = datetime.combine(d, time.max, tzinfo=tz)
    return start_local.astimezone(timezone.utc), end_local.astimezone(timezone.utc)
