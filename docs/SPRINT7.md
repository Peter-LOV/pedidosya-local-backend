# Sprint 7 — Auditoría, endurecimiento y orquestación con Docker Compose (U4)

Rama: `sprint-7-docker`

## Objetivo

Tomar el proyecto del Sprint 6 (U3 T4) y dejarlo listo para que **otro equipo lo levante en una máquina limpia con
un solo comando** (`docker compose up -d --build`) sin tocar ninguna línea de configuración, con imágenes mínimas
sin root, la base de datos y Redis aislados en una red interna, healthchecks reales y reinicio automático. Además se
agrega una **interfaz web** (React) para usar el sistema sin Postman.

## Fase 1 · Auditoría del Sprint 6 (antes)

| # | Hallazgo en el Sprint 6 | Riesgo | Corrección en el Sprint 7 |
|---|-------------------------|--------|---------------------------|
| 1 | `php-fpm` (maestro), `queue` y `scheduler` corrían como **root** | Una vulnerabilidad en PHP da root en el contenedor | `USER appuser` (UID 10001) en la imagen; código de solo lectura |
| 2 | La imagen final incluía **Composer**, `tests/`, `docs/`, `scripts/` (`COPY . .`) | Más superficie de ataque y más MB | Build multi-etapa: el runtime copia solo lo necesario |
| 3 | PostgreSQL publicado en `5441` y Redis en `6380` | Cualquiera en la red del host podía intentar conectarse | Sin `ports`: solo `expose` en la red `backend` (`internal: true`) |
| 4 | Contraseñas escritas en `docker-compose.yml` (`secret`, `postgres`) y en `01-roles.sql` | Secretos versionados en Git | Todo sale de `.env` (`env_file` + interpolación); el SQL pasa a `01-roles.sh` con variables |
| 5 | `APP_KEY` y `JWT_SECRET` había que generarlos y pegarlos a mano | El revisor tendría que editar `.env` | Se generan solos en el primer arranque y se guardan en el volumen `app_storage` (600) |
| 6 | *Bind mounts* de `./storage`, `./public` y de la configuración de Nginx | El contenedor depende de archivos del host y de sus permisos | Volúmenes con nombre; la configuración va dentro de las imágenes |
| 7 | Red `default` única para todo | Sin segmentación | Redes `edge` (entrada) y `backend` (interna, sin Internet) |
| 8 | Healthcheck de la API solo abría un socket TCP; queue, scheduler y Nginx sin healthcheck | "healthy" aunque Laravel fallara | Petición FastCGI real a `/api/v1/health`; healthchecks en todos los servicios |
| 9 | Sin límites de memoria ni rotación de logs; sin `cap_drop` | Un servicio podía agotar la máquina o el disco | `deploy.resources.limits`, logs 10 MB × 3, `cap_drop: [ALL]`, `no-new-privileges` |
| 10 | `APP_ENV=local`, `APP_DEBUG=true` | Trazas internas expuestas al cliente | `production` / `false` por defecto |
| 11 | Sin `trustProxies`: detrás de Nginx todas las peticiones parecían venir de la misma IP | El límite de intentos de login bloqueaba a todos a la vez | `trustProxies('*')` + Nginx sobrescribe `X-Forwarded-For` con la IP real |
| 12 | Datos de ejemplo con `db:seed` manual | Paso extra para el revisor | `RUN_SEED=true`: se siembra solo si la base está vacía |
| 13 | Sin interfaz: había que probar con Postman | Difícil de validar para otro equipo | SPA React servida por Nginx sin root, único puerto publicado |

## Fase 2 · Imagen multi-etapa y sin root

```
ext-builder  php:8.4-fpm-alpine + gcc/make/-dev → compila pdo_pgsql, pgsql, redis, intl, gd, zip, bcmath, pcntl, opcache
builder      + Composer → composer install --no-dev, dump-autoload --classmap-authoritative
test         + dependencias de desarrollo → PHPUnit (perfil "test", nunca se despliega)
runtime      php:8.4-fpm-alpine + solo librerías de ejecución + extensiones compiladas + código + vendor
```

- `appuser` (UID/GID 10001), sin shell de login. PHP-FPM ya no tiene `user = www-data` porque no arranca como root.
- El código pertenece a root (lectura); `appuser` solo puede escribir en `storage/` y `bootstrap/cache/`.
- El frontend sigue la misma idea: `node:22-alpine` compila la SPA y `nginx-unprivileged` (UID 101) la sirve.

### Medir la reducción de tamaño (antes vs. después)

La imagen del Sprint 6 se llama `pedidosya-local:latest` y la nueva `pedidosya-local-api:sprint7`, así que no se pisan.
Antes de reconstruir, márcala para no perderla:

```powershell
docker image ls pedidosya-local                       # debe aparecer :latest (Sprint 6)
docker tag pedidosya-local:latest pedidosya-local:antes
docker compose up -d --build                         # construye las imágenes del Sprint 7
docker image ls --format "table {{.Repository}}:{{.Tag}}\t{{.Size}}" | Select-String "pedidosya|REPOSITORY"
.\scripts\verificar-sprint7.ps1                      # calcula la reducción en MB y en %
```

Si ya no tienes la imagen del Sprint 6, constrúyela desde esa rama:
`git switch sprint-6-postgresql; docker build -t pedidosya-local:antes .; git switch sprint-7-docker`.

| Imagen | Tamaño |
|--------|-------:|
| Sprint 6 `pedidosya-local:antes` | ______ MB |
| Sprint 7 `pedidosya-local-api:sprint7` | ______ MB |
| **Reducción** | **______ MB (____ %)** |

> Completa la tabla con lo que muestra `docker image ls` en tu máquina (el script lo calcula). Los tamaños dependen de
> la versión de las imágenes base descargadas ese día, por eso no se escriben aquí de antemano.

## Fase 3 · Red interna y puertos

- Único puerto publicado: `${APP_PORT:-8080}:8080` del servicio `frontend`.
- `app` expone 9000 (FastCGI) solo a otros contenedores. PostgreSQL (5432) y Redis (6379) usan `expose`.
- `backend` es `internal: true`: sus contenedores no tienen salida a Internet (el script lo demuestra desde `queue`).
- Comprobación desde el host: `Test-NetConnection localhost -Port 5432` → `TcpTestSucceeded : False`.
  **Ojo:** si tienes PostgreSQL instalado en Windows, el 5432 responderá por ese servicio y no por Docker. La prueba
  válida en ese caso es `docker inspect` (no aparece `HostPort`) o detener el servicio local para la captura.

## Fase 4 · Healthchecks, dependencias y reinicio

| Servicio | Healthcheck | Espera a |
|----------|-------------|----------|
| postgres | `pg_isready -h 127.0.0.1 -U $APP_DB_USER -d $APP_DB_NAME` (TCP: solo pasa cuando terminó el script de inicio) | — |
| redis | `redis-cli ping` | — |
| app | petición FastCGI real a `GET /api/v1/health` con `cgi-fcgi`, espera `"status":"ok"` | postgres, redis |
| queue / scheduler | el proceso `artisan queue:work` / `schedule:work` sigue vivo | postgres, redis, app |
| frontend | `wget http://127.0.0.1:8080/healthz` | app |

Todos tienen `restart: unless-stopped`.

**Cómo demostrar el reinicio (importante):** `docker kill` y `docker stop` son paradas *manuales* y Docker **no**
aplica la política de reinicio en ese caso. Una caída real se simula terminando el proceso principal desde dentro:

```powershell
docker compose exec queue kill 1
docker compose ps queue                  # "Restarting" y luego "Up ... (healthy)"
docker inspect -f "{{.RestartCount}}" pedidosya-local-queue-1
```

### Errores encontrados al verificar (y corregidos)

- **El healthcheck de la API habría fallado siempre.** `cgi-fcgi` envía todo el entorno del proceso como parámetros
  FastCGI, y `trustProxies` necesita `REMOTE_ADDR`, que el healthcheck no mandaba (Laravel respondía 500). Se corrigió
  con `env -i REMOTE_ADDR=127.0.0.1 …`, probado contra PHP-FPM real con la misma configuración del pool.
- `disable_functions` en `php.ini` rompía el scheduler (usa `proc_open`), así que se quitó.
- El script de PostgreSQL debe ser ejecutable y no montarse desde el host: va dentro de una imagen propia.

## Fase 5 · Validación cruzada

Ver `docs/VALIDACION_CRUZADA_SPRINT7.md` (pasos para el revisor, plantilla del acta y qué capturas van en cada sección
del informe). El script `scripts/verificar-sprint7.ps1` recorre los 9 criterios de la Ficha y guarda todo en
`evidencias/verificacion-*.txt`.

## Interfaz web

| Rol | Pantallas |
|-----|-----------|
| Cliente | Menú con búsqueda y etiquetas, carrito con dirección e indicaciones, pago (tarjeta de prueba, transferencia, efectivo), mis pedidos con recorrido, avisos |
| Cocina | Tablero de comandas en tres columnas, refresco cada 5 s, tickets demorados en rojo |
| Reparto | Listos para retirar / mis entregas en camino, con dirección y teléfono |
| Administración | Resumen del día (ventas, ticket promedio, 7 días, tiempos, más vendidos, cobros), pedidos con filtro, catálogo y datos del negocio |

Los botones de cada pedido salen de `available_transitions` del servidor: la interfaz nunca ofrece una acción que la
máquina de estados vaya a rechazar. Para el tablero se agregó `GET /orders?with_items=1` (productos en la misma consulta,
sin N+1) con 3 pruebas nuevas.

## Archivos

| Archivo | Cambio |
|---------|--------|
| `Dockerfile` | Reescrito: 4 etapas, `USER appuser`, sin Composer en runtime |
| `docker/entrypoint.sh` | Reescrito: claves automáticas, espera a PostgreSQL, migra, siembra si está vacía, warm-up |
| `docker/php/fpm-pool.conf`, `php.ini` | Nuevos: pool sin root, `clear_env`, ping, `expose_php Off` |
| `docker/postgres/Dockerfile`, `init/01-roles.sh` | Nuevos (reemplazan `01-roles.sql`): rol y bases desde variables |
| `compose.yaml` | Nuevo (reemplaza `docker-compose.yml`) |
| `.env.example`, `.dockerignore`, `.gitignore` | Reescritos / ampliados |
| `frontend/**` | Nuevo: SPA React + `nginx.conf` + `Dockerfile` multi-etapa |
| `bootstrap/app.php` | `trustProxies` |
| `app/Http/Controllers/Api/V1/OrderController.php` | Filtro `with_items` |
| `phpunit.xml` | Claves fijas solo de prueba (`APP_KEY`, `JWT_SECRET`) |
| `tests/Feature/KitchenBoardTest.php` | Nuevo (3 pruebas) |
| `scripts/verificar-sprint7.ps1` | Nuevo: evidencia de los 9 criterios |
| `docker-compose.yml`, `docker/nginx/`, `docker/postgres/init/01-roles.sql` | Eliminados |

## Resultado de las pruebas

- `vendor/bin/phpunit`: **123 pruebas, 477 aserciones, todas OK** (120 del Sprint 6 + 3 nuevas).
- Recorrido completo en navegador (cliente → cocina → reparto → administración) sin errores en consola.
- Cadena Nginx → FastCGI → PHP-FPM probada con la misma `nginx.conf` y el mismo pool: SPA, rutas internas del SPA,
  `/api`, `/docs`, `/up`, `/healthz` y bloqueo de archivos ocultos (`/.env` → 404).
- Arranque del contenedor simulado como UID 10001 sobre una base vacía: genera claves, migra, siembra, y un segundo
  arranque no vuelve a sembrar.
