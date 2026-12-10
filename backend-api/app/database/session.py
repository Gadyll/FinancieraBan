from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker
from app.core.config import settings

_connect_args = {}
if settings.DB_URL.startswith("mysql"):
    # Mantener la sesión MySQL en UTC para que func.now() coincida con datetime.now(timezone.utc)
    _connect_args["init_command"] = "SET time_zone='+00:00'"

engine = create_engine(
    settings.DB_URL,
    pool_pre_ping=True,
    pool_recycle=1800,
    connect_args=_connect_args,
    echo=settings.DEBUG,
)

SessionLocal = sessionmaker(
    autocommit=False,
    autoflush=False,
    bind=engine
)


def get_db():
    """
    Dependency para obtener sesión de base de datos
    Se usa con Depends() en FastAPI
    """
    db = SessionLocal()
    try:
        yield db
    except Exception:
        db.rollback()
        raise
    finally:
        db.close()
