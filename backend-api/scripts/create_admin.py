"""
Script para crear el usuario ADMIN inicial de FinancieraBan.
Lee credenciales desde variables de entorno (ADMIN_USERNAME, ADMIN_EMAIL, ADMIN_PASSWORD)
o las solicita de forma interactiva sin contraseñas hardcodeadas.
"""
import getpass
import io
import os
import sys

sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding="utf-8", errors="replace")

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, BASE_DIR)

from sqlalchemy import func
from sqlalchemy.orm import Session

from app.core.security import hash_password
from app.database.session import SessionLocal
from app.models.user import User, UserRole


def _prompt_if_empty(env_key: str, label: str, secret: bool = False) -> str:
    val = os.getenv(env_key, "").strip()
    if val:
        return val
    if secret:
        return getpass.getpass(f"{label}: ").strip()
    return input(f"{label}: ").strip()


def create_admin() -> None:
    db: Session = SessionLocal()
    try:
        admin_exists = db.query(User).filter(User.role == UserRole.ADMIN).first()
        if admin_exists:
            print(f"[SKIP] Ya existe un usuario ADMIN ('{admin_exists.username}').")
            return

        username = _prompt_if_empty("ADMIN_USERNAME", "Username del ADMIN")
        email = _prompt_if_empty("ADMIN_EMAIL", "Email del ADMIN (opcional)") or None
        password = _prompt_if_empty("ADMIN_PASSWORD", "Contraseña del ADMIN (mín. 8 chars)", secret=True)

        if len(username) < 3 or len(password) < 8:
            raise ValueError("El username debe tener al menos 3 caracteres y la contraseña mínimo 8.")

        max_folio = db.query(func.max(User.user_number)).scalar()
        next_folio = (int(max_folio) if max_folio is not None else 0) + 1

        admin = User(
            user_number=next_folio,
            username=username,
            email=email,
            password_hash=hash_password(password),
            role=UserRole.ADMIN,
            is_active=True,
            token_version=1,
        )
        db.add(admin)
        db.commit()
        db.refresh(admin)

        print(f"[OK] ADMIN creado correctamente (id={admin.id}, folio={admin.user_number}, username={admin.username}).")
    except Exception as e:
        db.rollback()
        print(f"[ERROR] No se pudo crear ADMIN: {e}")
        sys.exit(1)
    finally:
        db.close()


if __name__ == "__main__":
    create_admin()
