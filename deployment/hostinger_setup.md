# 🚀 Guía de Despliegue en Producción (Hostinger VPS) — FinancieraBan

Guía paso a paso para desplegar la arquitectura completa en un **VPS Hostinger (KVM 2 recomendado con Ubuntu 24.04 LTS)**.

---

## 🏗️ Arquitectura de Producción

- **Panel Web Administrativo:** Laravel 12 (PHP 8.3-FPM + Nginx).
- **Backend API:** FastAPI (Python 3.10+ / Uvicorn + Systemd).
- **Base de Datos MySQL / MariaDB:** Dos bases separadas para aislamiento limpio:
  - `financieraban_api` — Core financiero (usuarios, clientes, avales, préstamos, calendario, pagos, tickets, OTP).
  - `financieraban_admin` — Sesiones cifradas, caché, colas y bitácora de auditoría web (`audit_logs`).
- **App Móvil:** Expo / React Native (`EXPO_PUBLIC_API_URL`).

---

## 1. Preparación de Bases de Datos MySQL

```sql
CREATE DATABASE financieraban_api CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE financieraban_admin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'financieraban_user'@'127.0.0.1' IDENTIFIED BY 'TU_PASSWORD_FUERTE';
GRANT ALL PRIVILEGES ON financieraban_api.* TO 'financieraban_user'@'127.0.0.1';
GRANT ALL PRIVILEGES ON financieraban_admin.* TO 'financieraban_user'@'127.0.0.1';
FLUSH PRIVILEGES;
```

---

## 2. Despliegue del Backend API (FastAPI)

1. **Subir código a `/var/www/financieraban/backend-api` y crear entorno virtual:**
   ```bash
   cd /var/www/financieraban/backend-api
   python3 -m venv venv
   source venv/bin/activate
   pip install --upgrade pip
   pip install -r requirements.txt
   ```

2. **Configurar `/var/www/financieraban/backend-api/.env` (basado en `.env.example`):**
   ```env
   APP_NAME=FinancieraBan API
   ENV=production
   DEBUG=False

   APP_TIMEZONE=America/Mexico_City
   APP_UTC_OFFSET_HOURS=-6

   JWT_SECRET=[GenerarCon_openssl_rand_-hex_32]
   JWT_ALGORITHM=HS256
   ACCESS_TOKEN_EXPIRE_MINUTES=30
   REFRESH_TOKEN_EXPIRE_DAYS=14

   DB_URL=mysql+pymysql://financieraban_user:TU_PASSWORD_FUERTE@127.0.0.1:3306/financieraban_api

   CORS_ORIGINS=https://admin.tudominio.com,https://api.tudominio.com
   TRUSTED_PROXIES=127.0.0.1,::1

   SMTP_HOST=smtp.gmail.com
   SMTP_PORT=587
   SMTP_TLS=True
   SMTP_USER=tu_correo@gmail.com
   SMTP_PASSWORD=tu_app_password
   SMTP_FROM=FinancieraBan <tu_correo@gmail.com>

   OTP_EXPIRE_MINUTES=5
   OTP_MAX_ATTEMPTS=5
   ```

3. **Ejecutar migraciones y crear el usuario ADMIN inicial:**
   ```bash
   source venv/bin/activate
   python -m alembic upgrade head
   python scripts/create_admin.py
   ```

4. **Crear servicio Systemd (`/etc/systemd/system/financieraban-api.service`):**
   ```ini
   [Unit]
   Description=FinancieraBan FastAPI Service
   After=network.target mysql.service

   [Service]
   User=www-data
   Group=www-data
   WorkingDirectory=/var/www/financieraban/backend-api
   ExecStart=/var/www/financieraban/backend-api/venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8000 --workers 4
   Restart=always
   RestartSec=3

   [Install]
   WantedBy=multi-user.target
   ```

5. **Activar servicio:**
   ```bash
   sudo systemctl daemon-reload
   sudo systemctl enable --now financieraban-api
   ```

---

## 3. Despliegue del Panel Web (Laravel 12)

1. **Configurar `/var/www/financieraban/web-admin/.env` (basado en `.env.example`):**
   ```env
   APP_NAME=FinancieraBan
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=
   APP_URL=https://admin.tudominio.com

   LOG_CHANNEL=stack
   LOG_STACK=daily
   LOG_LEVEL=warning

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=financieraban_admin
   DB_USERNAME=financieraban_user
   DB_PASSWORD=TU_PASSWORD_FUERTE

   SESSION_DRIVER=database
   SESSION_LIFETIME=120
   SESSION_ENCRYPT=true
   SESSION_SECURE_COOKIE=true
   SESSION_HTTP_ONLY=true
   SESSION_SAME_SITE=lax
   CACHE_STORE=database

   MYBANK_API_URL=http://127.0.0.1:8000/api/v1
   ```

2. **Instalar dependencias, migrar, compilar assets y asignar permisos:**
   ```bash
   cd /var/www/financieraban/web-admin
   composer install --no-dev --optimize-autoloader
   php artisan key:generate --force
   php artisan migrate --force
   npm ci && npm run build
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache

   sudo chown -R www-data:www-data /var/www/financieraban
   sudo chmod 600 /var/www/financieraban/backend-api/.env /var/www/financieraban/web-admin/.env
   sudo chmod -R 775 /var/www/financieraban/backend-api/storage
   sudo chmod -R 775 /var/www/financieraban/web-admin/storage
   sudo chmod -R 775 /var/www/financieraban/web-admin/bootstrap/cache
   ```

---

## 4. Nginx Reverse Proxy + SSL (HTTPS)

Crear `/etc/nginx/sites-available/financieraban.conf`:

```nginx
# Backend API FastAPI
server {
    listen 80;
    server_name api.tudominio.com;
    client_max_body_size 25M;
    server_tokens off;

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}

# Panel Web Laravel
server {
    listen 80;
    server_name admin.tudominio.com;
    root /var/www/financieraban/web-admin/public;
    client_max_body_size 25M;
    server_tokens off;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Habilitar sitio y emitir certificados SSL gratuitos:
```bash
sudo ln -s /etc/nginx/sites-available/financieraban.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d admin.tudominio.com -d api.tudominio.com
```

---

## 5. Respaldos Automáticos Diarios (Backups)

```bash
sudo mkdir -p /var/backups/financieraban
sudo chmod 700 /var/backups/financieraban
```

Agregar en `sudo crontab -e`:
```cron
0 2 * * * mysqldump -u financieraban_user -p'TU_PASSWORD_FUERTE' financieraban_api | gzip > /var/backups/financieraban/api_$(date +\%F).sql.gz
5 2 * * * mysqldump -u financieraban_user -p'TU_PASSWORD_FUERTE' financieraban_admin | gzip > /var/backups/financieraban/admin_$(date +\%F).sql.gz
0 3 * * 0 find /var/backups/financieraban/ -type f -name "*.sql.gz" -mtime +30 -delete
```

---

## 6. Compilación de la App Móvil (Expo / EAS)

1. Crear `mobile-app/.env` a partir de `mobile-app/.env.example`:
   ```env
   EXPO_PUBLIC_API_URL=https://api.tudominio.com/api/v1
   ```
2. Compilar binarios de producción:
   ```bash
   cd mobile-app
   eas build -p android --profile production
   eas build -p ios --profile production
   ```
