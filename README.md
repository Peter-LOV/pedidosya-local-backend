# PedidosYa Local — Backend multitenant de pedidos en línea

**Caso práctico U3:** desarrollo integral del backend para procesar flujos de trabajo específicos.
Laravel 13 · **PostgreSQL 16** · JWT · Redis · Colas · Docker.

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

API desacoplada (variante moderna de MVC): Laravel es el **controlador**, la vista es cualquier SPA que consuma JSON.

```
Cliente SPA ──JSON──► [ServerTiming] → [TenantMiddleware] → [auth:api JWT] → [role:…] → Controller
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
> `pedidosya` (lo crea `docker/postgres/init/01-roles.sql`). `php artisan app:warmup` avisa si no es así.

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
| PostgreSQL aún no acepta conexiones al levantar | Espera con `pg_isready` + reintentos; `depends_on: service_healthy` | `entrypoint.sh`, `docker-compose.yml` |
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

## 6. Instalación

### Opción A — Docker (todo incluido: PostgreSQL, Redis, PHP-FPM, Nginx, worker y scheduler)

```bash
cp .env.example .env
docker compose run --rm app php artisan key:generate --show   # copia el valor a APP_KEY en .env
docker compose run --rm app php artisan jwt:secret --show     # copia el valor a JWT_SECRET en .env
docker compose up -d --build                                  # migra y hace warm-up solo
docker compose exec app php artisan db:seed --force
```

- API: http://localhost:8000/api/v1/health/ready · Swagger: http://localhost:8000/docs
- PostgreSQL desde pgAdmin: `localhost:5433`, usuario `postgres` / `postgres` (la app usa `pedidosya` / `secret`).

### Opción B — Local (Windows/Linux con PostgreSQL instalado)

1. Habilita en `php.ini`: `extension=pdo_pgsql` y `extension=pgsql`.
2. Crea el rol y las bases (pgAdmin → Query Tool como `postgres`, o consola):
   ```bash
   psql -U postgres -f docker/postgres/init/01-roles.sql
   ```
3. Configura y migra:
   ```bash
   composer install
   cp .env.example .env            # en PowerShell: Copy-Item .env.example .env
   php artisan key:generate
   php artisan jwt:secret
   php artisan migrate:fresh --seed
   php artisan app:warmup
   ```
4. Levanta los procesos (tres terminales):
   ```bash
   php artisan serve
   php artisan queue:work --queue=payments,notifications,invoices,default
   php artisan schedule:work
   ```
5. *(Opcional)* Facturas en PDF real en lugar de HTML: `composer require barryvdh/laravel-dompdf`.

Sin Redis local, `.env.example` ya usa `QUEUE_CONNECTION=database` y `CACHE_STORE=database`.

## 7. Usuarios de prueba (contraseña `password`)

| Negocio (`X-Tenant`) | Admin | Cocina | Repartidor | Cliente |
|----------------------|-------|--------|------------|---------|
| `pizza-roma` | admin@pizzaroma.test | cocina@pizzaroma.test | repartidor@pizzaroma.test | cliente@pizzaroma.test |
| `burger-house` | admin@burgerhouse.test | cocina@burgerhouse.test | repartidor@burgerhouse.test | cliente@burgerhouse.test |
| `sushi-go` | admin@sushigo.test | cocina@sushigo.test | repartidor@sushigo.test | cliente@sushigo.test |

Pasarela simulada: `card_token = tok_rechazada` → 402, `tok_error` → 503, cualquier otro → aprobado.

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

## 9. Pruebas

Las pruebas corren sobre **PostgreSQL real** (base `pedidosya_test`, la crea el script de roles):

```bash
php artisan test
```

Incluyen: aislamiento por tenant, RLS con SQL crudo, restricciones CHECK, máquina de estados y roles, pagos (aprobado,
rechazado, doble cobro, pasarela caída, reembolso), colas y notificaciones, dashboard, configuración JSONB, etiquetas
N:M, salud y cabeceras de latencia. Smoke test de punta a punta: `scripts/smoke-sprint6.ps1`.

Comandos útiles:

```bash
php artisan tenant:status                       # lista negocios
php artisan tenant:status pizza-roma --suspend  # RF-01.2 (efecto inmediato: invalida la caché)
php artisan orders:expire-unpaid --minutes=30   # también corre cada 5 min con el scheduler
```

## 10. Documentación del proyecto

- `docs/REQUERIMIENTOS.md` — requerimientos funcionales y no funcionales con trazabilidad al código.
- `docs/SPRINT6.md` — cambios de la migración a PostgreSQL y nuevas funcionalidades.
- `docs/SPRINT2.md` … `docs/SPRINT5.md` — sprints anteriores.
