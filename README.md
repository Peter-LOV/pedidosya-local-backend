# PedidosYa Local — Pedidos en línea multitenant

**Caso práctico U3 + U4:** backend para procesar flujos de trabajo específicos, ahora con interfaz web y
orquestación endurecida con Docker Compose.
Laravel 13 · **PostgreSQL 16** · JWT · Redis · Colas · React 19 · Nginx · Docker Compose.

**Despliegue en una máquina limpia (solo Docker Desktop):**

```powershell
git clone <url-del-repo> pedidosya-local
cd pedidosya-local
Copy-Item .env.example .env        # Linux/macOS: cp .env.example .env
docker compose up -d --build
```

Abre **http://localhost:8080** y entra con una cuenta de demostración (sección 7). No hay que editar ningún archivo:
las claves de la aplicación se generan solas y la base se migra y se llena con datos de ejemplo en el primer arranque.

> Implementación de un backend multitenant (SaaS) para gestión de pedidos en línea, con aislamiento de datos en
> dos capas (Eloquent + Row Level Security de PostgreSQL), middlewares de autenticación y autorización, máquina de
> estados transaccional y estrategias para mitigar la latencia al levantar la aplicación.

---

## 1. Qué resuelve

Varios restaurantes (tenants) comparten **una sola instancia** de la API y **una sola base PostgreSQL**, pero ninguno
puede ver los datos de otro. Cada negocio tiene 4 roles: `admin`, `cocina`, `repartidor` y `cliente`.

```
pendiente ──pago──► pagado ──► confirmado ──► en_preparacion ──► listo ──► en_camino ──► entregado
    │                 │            │                │              │           │
    └─────────────────┴────────────┴────── cancelado (repone stock y reembolsa si estaba pagado)
```

| Diagrama de clase | Estado en el sistema                     | Quién lo ejecuta                     |
|-------------------|------------------------------------------|--------------------------------------|
| Pendiente         | `pendiente`                              | cliente (crea el pedido)             |
| Pagado            | `pagado`                                 | cliente / admin (`POST /pay`)        |
| Procesando        | `confirmado`, `en_preparacion`, `listo`  | cocina / admin                       |
| Enviado           | `en_camino` → `entregado`                | repartidor / admin                   |
| Cancelado         | `cancelado` (rollback de negocio)        | según el estado y el rol             |

## 2. Arquitectura

API desacoplada (variante moderna de MVC): Laravel es el **controlador** y la vista es la SPA de `frontend/`
(React), que solo consume JSON.

```
SPA React ──JSON──► [ServerTiming] → [TenantMiddleware] → [auth:api JWT] → [role:…] → Controller
                                                                                           │
                                                          FormRequest (validación) ◄───────┤
                                                          Service (lógica, DI)    ◄────────┤
                                                          Eloquent + TenantScope  ◄────────┤
                                                          PostgreSQL + RLS (ACID) ◄────────┘
                                                                   │ COMMIT
                                                          Evento ──► Listeners ──► Colas (Redis)
                                                                                 ├─ notificaciones
                                                                                 ├─ facturas PDF
                                                                                 └─ reembolsos
```

| Capa | Archivos |
|------|----------|
| Rutas (API v1) | `routes/api.php` |
| Middlewares | `TenantMiddleware`, `RoleMiddleware`, `ServerTiming` (`app/Http/Middleware`) |
| Validación | `app/Http/Requests/**` |
| Controladores | `app/Http/Controllers/Api/V1/**` |
| Servicios | `OrderService`, `OrderStateMachine`, `OrderStatusService`, `PaymentService`, `DashboardService` |
| Contratos (DI) | `app/Payments/PaymentGateway.php` → `FakePaymentGateway` (bind en `AppServiceProvider`) |
| Modelos | `app/Models/**` + trait `BelongsToTenant` + `TenantScope` |
| Jobs / Listeners | `app/Jobs/**`, `app/Listeners/**`, `app/Notifications/**` |
| Comandos | `app:warmup`, `orders:expire-unpaid`, `tenant:status` |
| Interfaz web | `frontend/src/**` (React 19 + Vite), servida por Nginx sin root |

### Flujo de procesamiento de un pedido (el de la clase, paso a paso)

1. **POST** `/api/v1/orders` con payload JSON.
2. `auth:api` valida la **firma del JWT**.
3. `TenantMiddleware` lee `tenant_id` del token e **inyecta el aislamiento**: Eloquent filtra por `tenant_id` y
   PostgreSQL recibe `set_config('app.current_tenant', …)` para sus políticas RLS.
4. `OrderService` abre una **transacción** y bloquea los productos (`SELECT … FOR UPDATE`) para no sobrevender.
5. Eloquent inserta pedido, ítems e historial y descuenta stock.
6. **COMMIT** en PostgreSQL y respuesta **201**. Lo lento (correo, factura) va a las colas después del commit.

## 3. Multitenancy: aislamiento en dos capas

| Capa | Dónde | Qué hace |
|------|-------|----------|
| 1. Aplicación | `TenantScope` + `BelongsToTenant` | Agrega `WHERE tenant_id = X` a toda consulta Eloquent y asigna `tenant_id` al crear. Sin contexto lanza error (fail-closed). |
| 2. Base de datos | Migración `2026_12_09_000006_enable_row_level_security` | Políticas **RLS** con `FORCE ROW LEVEL SECURITY`: aunque alguien use SQL crudo o `withoutGlobalScopes()`, PostgreSQL solo devuelve y modifica filas del tenant actual. Insertar en otro tenant falla con `violates row-level security policy`. |

Estrategia: *Shared Database + Shared Schema* con columna `tenant_id` en todas las tablas de negocio
(incluida la tabla puente `product_tag`). Un recurso de otro negocio responde **404** (no revela que existe).

> ⚠️ **Importante:** los roles `SUPERUSER` o `BYPASSRLS` de PostgreSQL ignoran RLS. La app debe conectarse con el rol
> `pedidosya` (lo crea `docker/postgres/init/01-roles.sh` con los datos de `.env`). `php artisan app:warmup` avisa si no es así.

**Hallazgo de rendimiento (comprobado con `EXPLAIN`):** con RLS activo, PostgreSQL **no puede usar un índice GIN
trigram para `ILIKE`** porque ese operador no es *leakproof* y debe evaluarse después de la política. Sí usa los índices
B-tree `(tenant_id, …)`, porque la igualdad de `bigint` es leakproof. Por eso la búsqueda del catálogo se apoya en
`(tenant_id, is_active)` y no se creó el índice trigram.

## 4. PostgreSQL: lo que aporta al modelo

- **Integridad referencial** con claves foráneas y `ON DELETE CASCADE / SET NULL`.
- **CHECK** de dominio: estados del pedido, roles, métodos y estados de pago.
- **CHECK aritméticos**: `total = subtotal + delivery_fee`, `line_total = unit_price * quantity`, precios ≥ 0, stock ≥ 0.
- **Índices únicos parciales**: una sola dirección predeterminada por cliente y **un solo pago vigente por pedido**
  (un doble clic en "Pagar" responde 409, nunca cobra dos veces).
- **JSONB**: configuración del negocio (`tenants.settings`), metadatos de pagos y notificaciones.
- **Agregados con `FILTER`, `generate_series` e intervalos** en el dashboard.
- **Índice parcial** `orders(created_at) WHERE status = 'pendiente'` para el comando de expiración.
- **Transacciones ACID + `SELECT … FOR UPDATE`** en creación de pedidos, cambios de estado y pagos.
- Zona horaria de la sesión = `APP_TIMEZONE`, para que `now()` de PostgreSQL y de Laravel coincidan.

## 5. Latencia al levantar la aplicación

| Problema | Medida aplicada | Dónde |
|----------|-----------------|-------|
| Arranque en frío de PHP (compilar miles de archivos) | OPcache sin validar timestamps + JIT | `docker/php/opcache.ini` |
| Laravel lee config/rutas/eventos en cada request | `php artisan optimize` antes de abrir el puerto | `docker/entrypoint.sh` |
| Búsqueda de clases en disco | Autoloader `--classmap-authoritative` | `Dockerfile` |
| PostgreSQL aún no acepta conexiones al levantar | Espera con reintentos (PDO); `depends_on: service_healthy` | `entrypoint.sh`, `compose.yaml` |
| La 1ª petición paga el handshake con BD/Redis | `php artisan app:warmup` antes del tráfico | `WarmupCommand` |
| Handshake TCP + auth a PostgreSQL en cada request | `DB_PERSISTENT=true` (seguro con RLS: el contexto se reaplica al conectar) | `config/database.php` |
| Consulta del tenant en cada request | `TenantResolver` con caché (Redis), invalidada al editar el negocio | `app/Support/TenantResolver.php` |
| Tareas lentas dentro del request (correo, PDF, reembolso) | Colas con `after_commit` y workers separados | `app/Jobs`, `app/Listeners` |
| El orquestador reinicia un contenedor que solo está "lento" | Liveness sin BD (`/health`) separado de readiness (`/health/ready`) | `HealthController` |
| N+1 y consultas lentas invisibles | `Server-Timing`/`X-Response-Time`, log de consultas > 200 ms y de lazy loading | `ServerTiming`, `AppServiceProvider` |
| Cobro externo con filas bloqueadas | La llamada a la pasarela ocurre **fuera** de la transacción | `PaymentService` |

**Medición** (cabecera `Server-Timing: boot`, 30 peticiones a `/api/v1/health`, entorno de prueba):

| Configuración | 1ª petición (frío) | Mediana (caliente) |
|---------------|-------------------:|-------------------:|
| Sin cachés ni OPcache | ≈ 280 ms | ≈ 20 ms |
| `artisan optimize` | ≈ 224 ms | ≈ 16 ms |
| `optimize` + OPcache | ≈ 241 ms | ≈ 14 ms |

La primera petición cuesta 10–15× más que una caliente. Por eso el contenedor hace el warm-up **antes** de recibir tráfico.
Puedes ver estas cabeceras en tu navegador: DevTools → Network → Timing.

## 6. Orquestación con Docker Compose (Sprint 7)

### Red y puertos

```
 Navegador del host ─► http://localhost:8080   (ÚNICO puerto publicado)
                    │
 ┌─ red edge (bridge) ┼───────────────────────────────────────────────────────┐
 │                    ▼                                                       │
 │   ┌──────────────────────────────┐   FastCGI :9000   ┌───────────────────┐ │
 │   │ frontend  nginx-unprivileged │ ────────────────► │ app  PHP-FPM 8.4  │ │
 │   │ uid 101 · :8080              │  /api /docs /up   │ uid 10001 · :9000 │ │
 │   │ SPA React + /healthz         │                   └─────────┬─────────┘ │
 │   └──────────────────────────────┘                             │           │
 └────────────────────────────────────────────────────────────────┼───────────┘
 ┌─ red backend (bridge, internal: sin salida a Internet) ────────┼───────────┐
 │                                                                │           │
 │   ┌──────────────────┐   ┌──────────────────┐   ┌──────────────┴────────┐  │
 │   │ queue  uid 10001 │   │ scheduler 10001  │   │ app (también aquí)    │  │
 │   └────────┬─────────┘   └────────┬─────────┘   └──────┬────────────────┘  │
 │            ▼                      ▼                    ▼                   │
 │   ┌──────────────────────────────┐   ┌───────────────────────────────┐     │
 │   │ postgres :5432  (solo expose)│   │ redis :6379  (solo expose)    │     │
 │   │ volumen pg_data              │   │ volumen redis_data (AOF)      │     │
 │   └──────────────────────────────┘   └───────────────────────────────┘     │
 └────────────────────────────────────────────────────────────────────────────┘
```

| Servicio | Imagen | Usuario | Puerto | Redes | Healthcheck | Reinicio |
|----------|--------|---------|--------|-------|-------------|----------|
| `frontend` | `nginx-unprivileged` + SPA | `nginx` (101) | **8080 publicado** | edge | `wget /healthz` | unless-stopped |
| `app` | API multi-etapa | `appuser` (10001) | 9000 (`expose`) | edge, backend | petición FastCGI real a `/api/v1/health` | unless-stopped |
| `queue` | API multi-etapa | `appuser` (10001) | — | backend | proceso `queue:work` vivo | unless-stopped |
| `scheduler` | API multi-etapa | `appuser` (10001) | — | backend | proceso `schedule:work` vivo | unless-stopped |
| `postgres` | `postgres:16-alpine` + init | `postgres` | 5432 (`expose`) | backend | `pg_isready -U <usuario> -d <base>` | unless-stopped |
| `redis` | `redis:7-alpine` | `redis` | 6379 (`expose`) | backend | `redis-cli ping` | unless-stopped |

PostgreSQL y Redis **no tienen `ports`**: desde el host la conexión se rechaza, pero los demás contenedores los alcanzan
por nombre (`postgres:5432`, `redis:6379`) gracias al DNS interno de Docker. La red `backend` es `internal`, así que
queue, scheduler, PostgreSQL y Redis tampoco pueden salir a Internet.

### Endurecimiento aplicado

- **Dockerfile multi-etapa** (`ext-builder` → `builder` → `test` → `runtime`): la imagen final no lleva compiladores,
  Composer, pruebas ni documentación; solo las extensiones ya compiladas, `vendor/` sin dependencias de desarrollo y
  el código. El frontend también es multi-etapa (`node` compila, `nginx` sirve).
- **Sin root**: `USER appuser` (UID 10001). El código pertenece a root y es de solo lectura; `appuser` solo escribe en
  `storage/` y `bootstrap/cache/`. Todos los servicios propios usan `cap_drop: [ALL]` y `no-new-privileges`.
- **Secretos fuera de Git y de la imagen**: `.env` está en `.gitignore` y `.dockerignore`. `APP_KEY` y `JWT_SECRET` se
  generan al azar en el primer arranque y se guardan en el volumen `app_storage` (permisos 600).
- **Arranque ordenado**: `depends_on: condition: service_healthy` (postgres/redis → app → frontend, queue, scheduler).
- **Resiliencia**: `restart: unless-stopped`, límites de memoria y rotación de logs (10 MB × 3).
- **Volúmenes con nombre** (`pg_data`, `redis_data`, `app_storage`) y ningún *bind mount* del código.

### Comandos útiles

```powershell
docker compose ps                                  # estado y salud
docker compose logs -f queue                       # jobs procesándose desde Redis
docker stats --no-stream                           # consumo por contenedor
docker compose exec app php artisan tenant:status  # comandos de Laravel
docker compose --profile test run --rm tests       # pruebas PHPUnit en contenedor aparte
docker compose down                                # detiene (los datos se conservan)
docker compose down -v                             # detiene y BORRA los datos
.\scripts\verificar-sprint7.ps1 -Todo               # verificación criterio por criterio (Ficha U4)
```

- Interfaz: http://localhost:8080 · API: http://localhost:8080/api/v1/health/ready · Swagger: http://localhost:8080/docs
- ¿El puerto 8080 está ocupado? Cambia `APP_PORT` en `.env`.
- Para entrar a PostgreSQL usa el contenedor: `docker compose exec postgres psql -U pedidosya -d pedidosya`.

### Desarrollo local sin Docker (opcional)

1. Habilita en `php.ini`: `extension=pdo_pgsql` y `extension=pgsql`.
2. Crea el rol y las bases como `postgres` (pgAdmin → Query Tool):
   ```sql
   CREATE ROLE pedidosya LOGIN PASSWORD 'tu-clave' NOSUPERUSER NOBYPASSRLS;
   CREATE DATABASE pedidosya OWNER pedidosya;
   CREATE DATABASE pedidosya_test OWNER pedidosya;
   ```
3. Configura y migra: `composer install`, copia `.env.example` a `.env` y ajusta `DB_HOST=127.0.0.1`,
   `QUEUE_CONNECTION=database`, `CACHE_STORE=database`; luego `php artisan key:generate`, `php artisan jwt:secret`,
   `php artisan migrate:fresh --seed`.
4. Procesos: `php artisan serve`, `php artisan queue:work --queue=payments,notifications,invoices,default`,
   `php artisan schedule:work`, y en `frontend/`: `npm install` + `npm run dev` (http://localhost:5173, con
   `API_URL=http://localhost:8000`).

## 7. Usuarios de prueba (contraseña `password`)

| Negocio (`X-Tenant`) | Admin | Cocina | Repartidor | Cliente |
|----------------------|-------|--------|------------|---------|
| `pizza-roma` | admin@pizzaroma.test | cocina@pizzaroma.test | repartidor@pizzaroma.test | cliente@pizzaroma.test |
| `burger-house` | admin@burgerhouse.test | cocina@burgerhouse.test | repartidor@burgerhouse.test | cliente@burgerhouse.test |
| `sushi-go` | admin@sushigo.test | cocina@sushigo.test | repartidor@sushigo.test | cliente@sushigo.test |

Pasarela simulada: `card_token = tok_rechazada` → 402, `tok_error` → 503, cualquier otro → aprobado.
En la pantalla de ingreso hay botones para entrar directamente con cada rol de `pizza-roma`.

| Rol | Qué ve en la interfaz |
|-----|-----------------------|
| Cliente | Menú con búsqueda y etiquetas, carrito, pago, seguimiento de sus pedidos y avisos |
| Cocina | Tablero de comandas (por aceptar → aceptados → en preparación), se actualiza cada 5 s |
| Reparto | Pedidos listos para retirar y sus entregas en camino, con dirección y teléfono |
| Administración | Resumen del día, pedidos con filtro por estado, catálogo (precio, stock, pausar) y datos del negocio |

## 8. Endpoints principales

Documentación interactiva completa en **`/docs`** (OpenAPI 3: `docs/openapi.yaml`).

| Método | Ruta | Rol |
|--------|------|-----|
| POST | `/tenants/register` | público |
| POST | `/auth/login` · `/auth/register` (header `X-Tenant`) | público |
| GET/PATCH | `/tenant` | todos / admin |
| GET | `/products?search=&tag=` · `/categories` · `/tags` | todos |
| POST | `/orders` | cliente |
| GET | `/orders` · `/orders/{id}` · `/orders/{id}/history` | según rol |
| POST | `/orders/{id}/pay` | cliente dueño / admin |
| PUT | `/orders/{id}/status` *(avanzar flujo genérico)* | según OrderStateMachine |
| PATCH | `/orders/{id}/confirm · preparing · ready · on-the-way · delivered · cancel` | según rol |
| GET | `/orders/{id}/invoice` · `/orders/{id}/payments` | según rol |
| GET/PATCH | `/notifications` · `/notifications/{id}/read` | dueño |
| GET | `/dashboard` | admin |
| GET | `/health` · `/health/ready` | público |

Todas las rutas van con el prefijo `/api/v1` y, en Docker, se sirven por http://localhost:8080.

## 9. Pruebas

Las pruebas corren sobre **PostgreSQL real** (base `pedidosya_test`, la crea el script de roles). En Docker, en un
contenedor aparte que nunca toca la base de desarrollo:

```powershell
docker compose --profile test run --rm tests        # 123 pruebas
```

Incluyen: aislamiento por tenant, RLS con SQL crudo, restricciones CHECK, máquina de estados y roles, pagos (aprobado,
rechazado, doble cobro, pasarela caída, reembolso), colas y notificaciones, dashboard, configuración JSONB, etiquetas
N:M, salud, cabeceras de latencia y el listado con productos del tablero de cocina. Smoke test de punta a punta:
`scripts/smoke-sprint6.ps1 -BaseUrl http://localhost:8080/api/v1`.

Comandos útiles:

```powershell
docker compose exec app php artisan tenant:status                       # lista negocios
docker compose exec app php artisan tenant:status pizza-roma --suspend  # efecto inmediato
docker compose exec app php artisan orders:expire-unpaid --minutes=30   # también lo corre el scheduler
```

## 10. Documentación del proyecto

- `docs/REQUERIMIENTOS.md` — requerimientos funcionales y no funcionales con trazabilidad al código.
- `docs/SPRINT7.md` — auditoría antes/después, endurecimiento con Docker Compose e interfaz web (U4).
- `docs/VALIDACION_CRUZADA_SPRINT7.md` — guía para el informe y la Ficha de validación cruzada.
- `docs/SPRINT6.md` — cambios de la migración a PostgreSQL y nuevas funcionalidades.
- `docs/SPRINT2.md` … `docs/SPRINT5.md` — sprints anteriores.
