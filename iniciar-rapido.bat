@echo off
title FinancieraBan - Inicio Rapido (OPcache + JIT + FastAPI)
echo =========================================================
echo   FINANCIERABAN - MODO DE ALTO RENDIMIENTO LOCAL
echo =========================================================

set "PHP_EXE=C:\laragon\bin\php\php-8.3.12-nts-Win32-vs16-x64\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php"

set "PY_EXE=%~dp0backend-api\venv\Scripts\python.exe"
if not exist "%PY_EXE%" set "PY_EXE=python"

echo [1/3] Precompilando caches de Laravel (config, rutas y vistas)...
cd /d "%~dp0web-admin"
"%PHP_EXE%" artisan config:cache >nul
"%PHP_EXE%" artisan route:cache >nul
"%PHP_EXE%" artisan view:cache >nul

echo [2/3] Iniciando API Financiera (FastAPI en http://127.0.0.1:8000)...
start "MYBANK FastAPI (8000)" cmd /k "cd /d "%~dp0backend-api" && "%PY_EXE%" -m uvicorn app.main:app --host 0.0.0.0 --port 8000"

echo [3/3] Iniciando Panel Web con Zend OPcache + JIT (http://127.0.0.1:8080)...
start "MYBANK Web Admin OPcache (8080)" cmd /k "cd /d "%~dp0web-admin" && "%PHP_EXE%" -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=128 -d opcache.max_accelerated_files=10000 -d opcache.revalidate_freq=2 -d opcache.jit_buffer_size=64M -d opcache.jit=1255 -S 0.0.0.0:8080 -t public vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

echo.
echo Listo! Abre en tu navegador: http://127.0.0.1:8080
echo (Usa 127.0.0.1 en lugar de localhost para evitar los 2s de espera IPv6 en Windows)
pause
