from functools import lru_cache
from pydantic import model_validator
from pydantic_settings import BaseSettings


class Settings(BaseSettings):
    APP_NAME: str = "MYBANK_API"
    ENV: str = "local"
    DEBUG: bool = False

    # Zona horaria operativa del negocio
    APP_TIMEZONE: str = "America/Mexico_City"
    APP_UTC_OFFSET_HOURS: int = -6

    # JWT
    JWT_SECRET: str
    JWT_ALGORITHM: str = "HS256"
    ACCESS_TOKEN_EXPIRE_MINUTES: int = 30
    REFRESH_TOKEN_EXPIRE_DAYS: int = 14

    # Database
    DB_URL: str = "sqlite:///./mybank.db"

    # CORS & Reverse Proxy
    CORS_ORIGINS: str = ""
    TRUSTED_PROXIES: str = "127.0.0.1,::1"

    # SMTP
    SMTP_HOST: str = "smtp.gmail.com"
    SMTP_PORT: int = 587
    SMTP_TLS: bool = True
    SMTP_USER: str = ""
    SMTP_PASSWORD: str = ""
    SMTP_FROM: str = "FinancieraBan <no-reply@financieraban.com>"

    # OTP
    OTP_EXPIRE_MINUTES: int = 5
    OTP_MAX_ATTEMPTS: int = 5

    @model_validator(mode="after")
    def _validate_production_security(self) -> "Settings":
        if self.ENV.lower() in ("production", "prod"):
            if self.DEBUG:
                raise ValueError("DEBUG no puede estar activo en entorno de producción.")
            if len(self.JWT_SECRET.strip()) < 32 or "tu_clave_secreta" in self.JWT_SECRET:
                raise ValueError("JWT_SECRET debe tener al menos 32 caracteres aleatorios en producción.")
        return self

    class Config:
        env_file = ".env"
        case_sensitive = True


@lru_cache()
def get_settings() -> Settings:
    return Settings()


settings = get_settings()
