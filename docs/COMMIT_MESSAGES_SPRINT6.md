# Commits recomendados – Sprint 6

Rama: `sprint-6-postgresql` (ya creada). Ejecuta en PowerShell, **en este orden**, desde la raíz del proyecto.
Antes de empezar, confirma que `php artisan test` pasa.

---

## Commit 1 – PostgreSQL como motor
```powershell
git add config/database.php config/app.php config/tenancy.php .env.example phpunit.xml docker/postgres
git commit -m "feat(database): PostgreSQL como motor obligatorio" -m "- Conexión pgsql por defecto, rol sin superusuario y bases pedidosya / pedidosya_test
- Zona horaria de la sesión igual a APP_TIMEZONE
- Conexiones persistentes opcionales (DB_PERSISTENT)
- Las pruebas corren sobre PostgreSQL real"
```

## Commit 2 – Migraciones nuevas
```powershell
git add database/migrations/2026_12_09_000001_add_settings_to_tenants_table.php database/migrations/2026_12_09_000002_create_payments_table.php database/migrations/2026_12_09_000003_create_tags_and_product_tag_tables.php database/migrations/2026_12_09_000004_create_notifications_table.php
git commit -m "feat(database): settings JSONB, pagos, etiquetas N:M y notificaciones" -m "- tenants.settings en JSONB
- Tabla payments y orders.paid_at / invoice_path
- Tabla puente product_tag con tenant_id
- Tabla notifications"
```

## Commit 3 – Integridad y Row Level Security
```powershell
git add database/migrations/2026_12_09_000005_add_postgres_constraints_and_indexes.php database/migrations/2026_12_09_000006_enable_row_level_security.php app/Support/Tenancy.php app/Support/TenantResolver.php app/Http/Middleware/TenantMiddleware.php app/Models/Tenant.php
git commit -m "feat(tenancy): Row Level Security y restricciones CHECK en PostgreSQL" -m "- CHECK de estados, roles, montos y totales
- Índices únicos parciales: una dirección predeterminada y un pago vigente por pedido
- Políticas RLS con FORCE; Tenancy sincroniza app.current_tenant en la sesión
- TenantResolver cachea el tenant como array (Laravel 13 no deserializa objetos)"
```

## Commit 4 – Estado pagado y pagos
```powershell
git add app/Enums app/Models/Order.php app/Models/Payment.php app/Payments app/Exceptions/PaymentException.php app/Services/OrderStateMachine.php app/Services/OrderStatusService.php app/Services/PaymentService.php app/Services/OrderService.php app/Http/Controllers/Api/V1/PaymentController.php app/Http/Requests/Order/PayOrderRequest.php app/Http/Resources/PaymentResource.php app/Http/Resources/OrderResource.php app/Http/Controllers/Api/V1/OrderController.php
git commit -m "feat(orders): estado pagado y procesamiento seguro del pago" -m "- Flujo pendiente → pagado → confirmado → ... → entregado
- PaymentGateway (contrato) inyectado por el Service Container
- Pago en 3 fases: la pasarela se llama fuera de la transacción
- 402 rechazado, 409 doble cobro, 503 pasarela caída
- Cancelar un pedido pagado marca el reembolso"
```

## Commit 5 – Avanzar flujo genérico
```powershell
git add app/Http/Controllers/Api/V1/OrderStatusController.php app/Http/Requests/Order/UpdateOrderStatusRequest.php
git commit -m "feat(orders): PUT /orders/{id}/status para avanzar el flujo" -m "- Mismas reglas de rol (403) y de flujo (422) que los endpoints explícitos
- 'pagado' solo se alcanza cobrando"
```

## Commit 6 – Colas, jobs y notificaciones
```powershell
git add config/queue.php app/Jobs app/Listeners app/Notifications app/Http/Controllers/Api/V1/InvoiceController.php app/Http/Controllers/Api/V1/NotificationController.php resources/views/invoices
git commit -m "feat(queues): facturas, reembolsos y notificaciones en segundo plano" -m "- Colas payments, notifications e invoices con after_commit
- GenerateOrderInvoice (PDF con dompdf o HTML), ProcessPaymentRefund con reintentos
- Notificación al cliente por correo y en la app"
```

## Commit 7 – Configuración del negocio, etiquetas y dashboard
```powershell
git add app/Http/Controllers/Api/V1/TenantController.php app/Http/Requests/Tenant/UpdateTenantRequest.php app/Http/Resources/TenantResource.php app/Models/Tag.php app/Models/Product.php app/Http/Controllers/Api/V1/TagController.php app/Http/Resources/TagResource.php app/Http/Resources/ProductResource.php app/Http/Controllers/Api/V1/ProductController.php app/Http/Requests/Product app/Services/DashboardService.php app/Http/Controllers/Api/V1/DashboardController.php
git commit -m "feat(api): configuración JSONB del negocio, etiquetas N:M y dashboard" -m "- PATCH /tenant fusiona settings (horarios, zona, costo de envío)
- Etiquetas con tabla puente y filtro ?tag=; búsqueda con ILIKE
- GET /dashboard con FILTER, generate_series e intervalos de PostgreSQL"
```

## Commit 8 – Latencia y observabilidad
```powershell
git add app/Http/Middleware/ServerTiming.php app/Http/Controllers/HealthController.php app/Providers/AppServiceProvider.php app/Console bootstrap/app.php routes Dockerfile docker-compose.yml .dockerignore docker/entrypoint.sh docker/php docker/nginx config/orders.php
git commit -m "feat(perf): mitigación de la latencia al levantar" -m "- PHP-FPM + OPcache/JIT, Nginx, worker y scheduler en Docker
- Entrypoint: espera a PostgreSQL, optimize, migrate y warm-up
- app:warmup, orders:expire-unpaid y tenant:status
- Server-Timing, log de consultas lentas y sondas liveness/readiness"
```

## Commit 9 – Seeders, pruebas y documentación
```powershell
git add database/seeders tests docs scripts/smoke-sprint6.ps1 resources/views/docs README.md
git commit -m "test(docs): pruebas sobre PostgreSQL, OpenAPI y documentación del Sprint 6" -m "- Pruebas de pagos, RLS, colas, dashboard, configuración y etiquetas
- Seeders con el flujo completo
- OpenAPI 3 + Swagger UI en /docs, requerimientos con trazabilidad"
```

## Publicar
```powershell
git push -u origin sprint-6-postgresql
```
