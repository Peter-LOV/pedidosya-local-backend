#!/bin/sh
# =====================================================================
# Se ejecuta UNA sola vez, cuando el volumen pg_data está vacío.
#
# Crea el rol de la aplicación SIN privilegios de superusuario (requisito
# para que PostgreSQL aplique Row Level Security) y las bases de la app y
# de pruebas. Las credenciales NO están en este archivo: llegan como
# variables de entorno desde .env (compose.yaml → servicio postgres).
# =====================================================================
set -eu

: "${APP_DB_USER:?falta APP_DB_USER}"
: "${APP_DB_PASSWORD:?falta APP_DB_PASSWORD}"
: "${APP_DB_NAME:?falta APP_DB_NAME}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
     -v app_user="$APP_DB_USER" \
     -v app_pass="$APP_DB_PASSWORD" \
     -v app_db="$APP_DB_NAME" <<'SQL'
SELECT format('CREATE ROLE %I LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS', :'app_user', :'app_pass')
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'app_user')\gexec

SELECT format('CREATE DATABASE %I OWNER %I ENCODING ''UTF8'' TEMPLATE template0', :'app_db', :'app_user')
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = :'app_db')\gexec

SELECT format('CREATE DATABASE %I OWNER %I ENCODING ''UTF8'' TEMPLATE template0', :'app_db' || '_test', :'app_user')
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = :'app_db' || '_test')\gexec

-- Nadie más puede conectarse a las bases de la aplicación
SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', :'app_db')\gexec
SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', :'app_db' || '_test')\gexec
SQL

echo "[init] rol '${APP_DB_USER}' y bases '${APP_DB_NAME}' / '${APP_DB_NAME}_test' listos"
