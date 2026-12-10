#!/bin/sh
# ------------------------------------------------------------------
# Arranque controlado del contenedor (mitiga la latencia del cold start)
#
#   1. Espera a que PostgreSQL acepte conexiones (con reintentos).
#   2. Cachea configuración, rutas, eventos y vistas (php artisan optimize).
#   3. Ejecuta migraciones pendientes (solo el contenedor "app", con --isolated
#      para que dos réplicas no migren a la vez).
#   4. Warm-up: abre la conexión a BD/Redis y precarga la caché de tenants,
#      así la PRIMERA petición real no paga esos costos.
# ------------------------------------------------------------------
set -e

ROLE="${CONTAINER_ROLE:-app}"
echo "[entrypoint] rol=${ROLE}"

# 0) Permisos: ./storage se monta como volumen y pisa el chown de la imagen.
#    Si artisan corre como root crea laravel.log como root (644) y los workers
#    de php-fpm (www-data) ya no pueden escribirlo -> 500 en cualquier petición
#    que registre un log. Por eso: storage es de www-data y artisan, queue y
#    scheduler corren como www-data.
if [ "$(id -u)" = "0" ]; then
  chown -R www-data:www-data storage bootstrap/cache 2>/dev/null \
    || chmod -R a+rwX storage bootstrap/cache
  as_app() { su-exec www-data "$@"; }
else
  as_app() { "$@"; }
fi

# 1) Esperar a PostgreSQL (se prueba una conexión real con PDO)
tries=0
until php -r 'try { new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { exit(1); }'; do
  tries=$((tries + 1))
  if [ "$tries" -ge 60 ]; then
    echo "[entrypoint] PostgreSQL no respondió en 60 intentos" >&2
    exit 1
  fi
  echo "[entrypoint] esperando PostgreSQL... (${tries})"
  sleep 1
done
echo "[entrypoint] PostgreSQL listo"

# 2) Caches de framework (config, rutas, eventos, vistas)
as_app php artisan optimize

# 3) Migraciones (solo una vez, desde el contenedor app)
if [ "$ROLE" = "app" ] && [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  as_app php artisan migrate --force --isolated
fi

# 4) Warm-up de conexiones y caches
if [ "$ROLE" = "app" ]; then
  as_app php artisan app:warmup || echo "[entrypoint] warm-up con advertencias (se continúa)"
fi

# php-fpm necesita arrancar como root (él mismo baja a www-data);
# queue y scheduler corren directamente como www-data.
if [ "$1" != "php-fpm" ] && [ "$(id -u)" = "0" ]; then
  exec su-exec www-data "$@"
fi
exec "$@"