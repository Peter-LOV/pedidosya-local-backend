#!/bin/sh
# =====================================================================
# Arranque controlado del contenedor (Sprint 7) — se ejecuta como appuser
#
#   0. Secretos: si APP_KEY / JWT_SECRET vienen vacíos en .env, se generan
#      UNA vez y se guardan en el volumen nombrado de storage (permisos 600).
#      Así el repositorio no contiene secretos y un despliegue limpio funciona
#      sin editar ninguna línea de configuración.
#   1. Espera a que PostgreSQL acepte conexiones (conexión real con PDO).
#   2. Cachea configuración, rutas, eventos y vistas (php artisan optimize).
#   3. Solo el contenedor "app": migraciones (--isolated) y datos de demo
#      si la base está vacía (RUN_SEED=true).
#   4. Warm-up de conexiones y cachés antes de recibir tráfico.
# =====================================================================
set -eu

ROLE="${CONTAINER_ROLE:-app}"
SECRETS_DIR="/var/www/html/storage/app/private/.secrets"

log() { echo "[entrypoint:${ROLE}] $*"; }

log "usuario=$(id -un) uid=$(id -u) gid=$(id -g)"

# ---------------------------------------------------------------------
# 0) Secretos de la aplicación
# ---------------------------------------------------------------------
# load_secret NOMBRE ARCHIVO COMANDO_GENERADOR
load_secret() {
  name="$1"; file="$SECRETS_DIR/$2"; generator="$3"
  current="$(printenv "$name" 2>/dev/null || true)"

  if [ -n "$current" ]; then
    return 0                                   # definido en .env: manda .env
  fi

  if [ ! -s "$file" ]; then
    if [ "$ROLE" = "app" ]; then
      umask 077
      mkdir -p "$SECRETS_DIR"
      php -r "$generator" > "$file.tmp" && mv "$file.tmp" "$file"
      log "secreto $name generado y guardado en el volumen"
    else
      # queue / scheduler esperan a que "app" lo genere
      i=0
      while [ ! -s "$file" ]; do
        i=$((i + 1))
        [ "$i" -ge 60 ] && { log "ERROR: $name no está disponible"; exit 1; }
        sleep 1
      done
    fi
  fi

  export "$name=$(cat "$file")"
}

load_secret APP_KEY    app_key    'echo "base64:".base64_encode(random_bytes(32));'
load_secret JWT_SECRET jwt_secret 'echo bin2hex(random_bytes(32));'

# ---------------------------------------------------------------------
# 1) Esperar a PostgreSQL
# ---------------------------------------------------------------------
tries=0
until php -r 'try { new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); }' 2>/dev/null; do
  tries=$((tries + 1))
  if [ "$tries" -ge 60 ]; then
    log "PostgreSQL no respondió en 60 intentos"
    exit 1
  fi
  log "esperando PostgreSQL... (${tries})"
  sleep 1
done
log "PostgreSQL listo"

# ---------------------------------------------------------------------
# 2) Cachés del framework (incluye la configuración con los secretos ya cargados)
# ---------------------------------------------------------------------
php artisan optimize --no-ansi

# ---------------------------------------------------------------------
# 3) Migraciones y datos de demostración (solo el contenedor app)
# ---------------------------------------------------------------------
if [ "$ROLE" = "app" ]; then
  if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --isolated --no-ansi
  fi

  if [ "${RUN_SEED:-false}" = "true" ]; then
    tenants="$(php -r 'try { $p = new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); echo (int) $p->query("select count(*) from tenants")->fetchColumn(); } catch (Throwable $e) { echo -1; }')"
    if [ "$tenants" = "0" ]; then
      log "base vacía: cargando datos de demostración"
      php artisan db:seed --force --no-ansi
    else
      log "datos existentes (${tenants} negocios): no se vuelve a sembrar"
    fi
  fi

  # 4) Warm-up
  php artisan app:warmup --no-ansi || log "warm-up con advertencias (se continúa)"
fi

log "iniciando: $*"
exec "$@"
