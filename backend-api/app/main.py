from contextlib import asynccontextmanager
import logging
import os

from fastapi import FastAPI, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from uvicorn.middleware.proxy_headers import ProxyHeadersMiddleware

from app.api.v1.router import router as v1_router
from app.core.config import settings
from app.core.exceptions import MyBankException
from app.database.init_db import init_db

logger = logging.getLogger("uvicorn.error")

BASE_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
TICKETS_DIR = os.path.join(BASE_DIR, "storage", "tickets")
os.makedirs(TICKETS_DIR, exist_ok=True)

IS_PROD = settings.ENV.lower() in ("production", "prod")


@asynccontextmanager
async def lifespan(app: FastAPI):
    init_db()
    yield


app = FastAPI(
    title=settings.APP_NAME,
    lifespan=lifespan,
    # En producción se ocultan Swagger / ReDoc / OpenAPI público
    docs_url=None if IS_PROD else "/docs",
    redoc_url=None if IS_PROD else "/redoc",
    openapi_url=None if IS_PROD else "/openapi.json",
)

# Reverse Proxy seguro: confiar únicamente en proxies configurados (ej. Nginx local 127.0.0.1)
trusted_proxies = [h.strip() for h in settings.TRUSTED_PROXIES.split(",") if h.strip()]
if trusted_proxies:
    app.add_middleware(ProxyHeadersMiddleware, trusted_hosts=trusted_proxies)

# CORS estricto: nunca permitir comodín abierto con credenciales en producción
origins = [o.strip() for o in settings.CORS_ORIGINS.split(",") if o.strip()]
if not origins and not IS_PROD:
    origins = [
        "http://localhost:8000",
        "http://127.0.0.1:8000",
        "http://localhost:5173",
        "http://127.0.0.1:5173",
        "http://localhost:3000",
        "http://localhost:8081",
    ]

if origins:
    app.add_middleware(
        CORSMiddleware,
        allow_origins=origins,
        allow_credentials=True,
        allow_methods=["GET", "POST", "PUT", "PATCH", "DELETE", "OPTIONS"],
        allow_headers=["Authorization", "Content-Type", "Accept"],
    )


@app.middleware("http")
async def security_headers_middleware(request: Request, call_next):
    response = await call_next(request)
    response.headers["X-Content-Type-Options"] = "nosniff"
    response.headers["X-Frame-Options"] = "DENY"
    response.headers["Referrer-Policy"] = "strict-origin-when-cross-origin"
    if request.url.path.startswith("/api/"):
        response.headers["Cache-Control"] = "no-store"
    return response


# Routers (los PDFs de tickets ahora se sirven autenticados en /api/v1/tickets/{ticket_number}/pdf)
app.include_router(v1_router)


@app.get("/health")
async def health():
    return {"status": "ok"}


@app.exception_handler(MyBankException)
async def mybank_exception_handler(request: Request, exc: MyBankException):
    return JSONResponse(
        status_code=400,
        content={"error": exc.message, "details": exc.details},
    )


@app.exception_handler(Exception)
async def generic_exception_handler(request: Request, exc: Exception):
    logger.exception(f"Unhandled error processing {request.method} {request.url.path}: {exc}")
    return JSONResponse(
        status_code=500,
        content={"error": "Error interno del servidor"},
    )
