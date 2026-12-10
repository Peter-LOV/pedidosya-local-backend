# Sprint 6 — Migración a PostgreSQL y cierre del caso práctico

Rama: `sprint-6-postgresql`

## Por qué

El caso práctico exige **PostgreSQL**. El código de los sprints 1–5 ya usaba Eloquent y el Query Builder, así que no hubo
que reescribirlo: se cambió el motor y se aprovecharon funciones propias de PostgreSQL. Además, se completaron las
partes del flujo del negocio que faltaban (pago, colas, facturas, notificaciones, dashboard y latencia).

## Cambios

### Base de datos
- Conexión por defecto `pgsql` (`config/database.php`, `.env.example`, `phpunit.xml`); se eliminaron MySQL y SQLite.
- Rol propio **sin superusuario** y bases `pedidosya` / `pedidosya_test`: `docker/postgres/init/01-roles.sql`.
- Migraciones nuevas (todas reversibles):
  - `…000001` `tenants.settings` **JSONB**, teléfono y logo.
  - `…000002` tabla `payments` y columnas `orders.paid_at` / `invoice_path`.
  - `…000003` `tags` + tabla puente `product_tag` (**N:M**).
  - `…000004` `notifications` (JSONB).
  - `…000005` **CHECK** de dominio y aritméticos, **índices únicos parciales**, índice parcial de pendientes.
  - `…000006` **Row Level Security** con `FORCE` en todas las tablas de negocio.
- Búsqueda con `ILIKE`; zona horaria de la sesión = `APP_TIMEZONE`.

### Flujo del negocio
- Nuevo estado `pagado` entre `pendiente` y `confirmado`. La cocina solo ve pedidos pagados.
- `PaymentService` en 3 fases (reserva → pasarela fuera de la transacción → resultado).
- `PaymentGateway` (contrato) + `FakePaymentGateway`, inyectados por el Service Container.
- Cancelar un pedido pagado → reembolso en cola. `orders:expire-unpaid` cancela pedidos sin pagar.
- `PUT /orders/{id}/status` genérico, con las mismas reglas que los endpoints explícitos.

### Trabajo en segundo plano
- Colas `payments`, `notifications`, `invoices` con `after_commit`.
- Jobs: `GenerateOrderInvoice` (PDF con dompdf si está instalado; si no, HTML), `ProcessPaymentRefund`.
- Listener en cola `SendOrderStatusNotification` → correo + notificación en la app.

### Latencia
- Docker: PHP-FPM 8.4 + OPcache/JIT, Nginx, `entrypoint.sh` (espera a PostgreSQL → optimize → migrate → warm-up).
- `app:warmup`, `TenantResolver` con caché, `DB_PERSISTENT`, `ServerTiming`, log de consultas lentas.
- Sondas `/health` (liveness) y `/health/ready` (readiness).

### Otros
- `PATCH /tenant` (configuración JSONB), `GET /dashboard`, `/notifications`, `/tags`.
- `tenant:status` para activar/suspender negocios.
- OpenAPI 3 en `docs/openapi.yaml`, Swagger UI en `/docs`.
- Seeders con el flujo completo y pedidos con fechas anteriores para el dashboard.

## Hallazgos durante el desarrollo

1. **RLS bloquea los índices trigram:** con RLS, PostgreSQL no puede usar un índice GIN para `ILIKE` (operador no
   leakproof). Se comprobó con `EXPLAIN` y se usa el B-tree `(tenant_id, is_active)`.
2. **Laravel 13 no deserializa objetos de la caché** (`serializable_classes = false`). Cachear el modelo `Tenant`
   devolvía `__PHP_Incomplete_Class` con Redis/database (los tests con caché `array` no lo detectaban). Se cachean
   arrays de atributos y hay una prueba de regresión con un store que serializa.
3. **Cola `sync` y contexto de tenant:** con `sync` el job corre dentro de la petición; limpiar el tenant antes de cada
   job dejaba al resto de la petición sin contexto. Solo se limpia en workers reales y los jobs usan `Tenancy::run()`.

## Cómo probar

```bash
php artisan migrate:fresh --seed
php artisan test                                   # 120 pruebas sobre PostgreSQL
php artisan queue:work --stop-when-empty           # procesa facturas, notificaciones y reembolsos del seeder
powershell -ExecutionPolicy Bypass -File .\scripts\smoke-sprint6.ps1
```
