"""
reset_db.py — FinancieraBan
Limpia completamente la base de datos y recrea únicamente el perfil ADMIN.
Requiere confirmación explícita y credenciales vía entorno o prompt interactivo
(sin contraseñas de prueba hardcodeadas).
"""
import getpass
import io
import os
import sys

sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding="utf-8", errors="replace")

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, BASE_DIR)

from sqlalchemy import text
from sqlalchemy.orm import Session

from app.core.config import settings
from app.core.security import hash_password
from app.database.session import SessionLocal, engine
from app.models.user import User, UserRole

TABLES_IN_ORDER = [
    "tickets",
    "loan_surcharges",
    "payments",
    "loan_schedule",
    "loans",
    "client_assignments",
    "guarantors",
    "clients",
    "otp_codes",
    "trusted_devices",
    "users",
]


def reset_database(username: str, email: str | None, password: str) -> None:
    db: Session = SessionLocal()
    try:
        with engine.connect() as conn:
            conn.execute(text("SET FOREIGN_KEY_CHECKS = 0;"))
            for table in TABLES_IN_ORDER:
                conn.execute(text(f"TRUNCATE TABLE `{table}`;"))
                print(f"  [OK] Tabla '{table}' limpiada (AUTO_INCREMENT = 1)")
            conn.execute(text("SET FOREIGN_KEY_CHECKS = 1;"))
            conn.commit()

        admin = User(
            user_number=1,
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

        print(f"\n[OK] Base de datos reiniciada. ADMIN '{admin.username}' creado (id={admin.id}, folio=1).")
    except Exception as e:
        db.rollback()
        print(f"[ERROR] Falló el reinicio de base de datos: {e}")
        sys.exit(1)
    finally:
        db.close()


if __name__ == "__main__":
    if settings.ENV.lower() in ("production", "prod") and os.getenv("ALLOW_PROD_RESET") != "1":
        print("[BLOQUEADO] reset_db.py está deshabilitado en producción (define ALLOW_PROD_RESET=1 si es intencional).")
        sys.exit(1)

    print("ADVERTENCIA: Este script eliminará TODOS los datos y recreará solo el ADMIN.")
    confirm = input("Escribe 'CONFIRMAR' para continuar: ").strip()
    if confirm != "CONFIRMAR":
        print("Operación cancelada.")
        sys.exit(0)

    adm_user = os.getenv("ADMIN_USERNAME", "").strip() or input("Username ADMIN: ").strip()
    adm_email = (os.getenv("ADMIN_EMAIL", "").strip() or input("Email ADMIN (opcional): ").strip()) or None
    adm_pass = os.getenv("ADMIN_PASSWORD", "").strip() or getpass.getpass("Contraseña ADMIN (mín. 8 chars): ").strip()

    if len(adm_user) < 3 or len(adm_pass) < 8:
        print("[ERROR] Username mínimo 3 caracteres y contraseña mínimo 8 caracteres.")
        sys.exit(1)

    reset_database(adm_user, adm_email, adm_pass)
