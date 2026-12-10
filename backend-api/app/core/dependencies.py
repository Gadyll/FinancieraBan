from fastapi import Depends, HTTPException, status
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from sqlalchemy.orm import Session

from app.core.security import decode_access_token, get_subject
from app.database.session import get_db
from app.models.client_assignment import ClientAssignment
from app.models.user import User, UserRole

bearer_scheme = HTTPBearer(auto_error=False)


def is_admin(user: User) -> bool:
    return user.role in (UserRole.ADMIN, "ADMIN")


def get_current_user(
    credentials: HTTPAuthorizationCredentials = Depends(bearer_scheme),
    db: Session = Depends(get_db),
) -> User:
    """
    Devuelve el usuario autenticado por JWT (access token).
    - Requiere Bearer token válido y activo.
    - Exige coincidencia estricta de token_version (`tv`) para sesión única concurrente.
    """
    if credentials is None or not credentials.credentials:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="No autenticado (falta token).",
        )

    try:
        payload = decode_access_token(credentials.credentials)
        user_id = int(get_subject(payload))
    except Exception:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token inválido o expirado.",
        )

    user = db.query(User).filter(User.id == user_id).first()
    if not user or not user.is_active:
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Usuario inválido o inactivo.",
        )

    # Validación estricta de sesión única concurrente (no se permite omitir `tv`)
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

    return user


def require_admin(current_user: User = Depends(get_current_user)) -> User:
    if not is_admin(current_user):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="Solo administradores pueden realizar esta acción.",
        )
    return current_user


def ensure_client_access(db: Session, current_user: User, client_id: int) -> None:
    """
    Verifica autorización a nivel de cliente (prevención de IDOR):
    - ADMIN: acceso total.
    - USER (cobrador): únicamente clientes con asignación activa a su usuario.
    """
    if is_admin(current_user):
        return

    allowed = (
        db.query(ClientAssignment.id)
        .filter(
            ClientAssignment.client_id == client_id,
            ClientAssignment.user_id == current_user.id,
            ClientAssignment.is_active.is_(True),
        )
        .first()
    )
    if not allowed:
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="No tienes permisos para acceder a este cliente o sus operaciones.",
        )
