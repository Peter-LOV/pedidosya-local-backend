# Requerimientos — PedidosYa Local (versión PostgreSQL)

Trazabilidad entre cada requerimiento, dónde se implementa y qué prueba lo verifica.
Estado: ✅ implementado y probado.

## 1. Requerimientos funcionales

### RF-01 Gestión de tenants (negocios)
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-01.1 | Registrar un nuevo negocio y su admin | `POST /tenants/register` · `TenantController@register` | `AuthTest` |
| RF-01.2 | Activar / suspender un negocio | `php artisan tenant:status {slug} --suspend/--activate` · `TenantMiddleware` responde 403 | `DashboardAndSettingsTest::test_suspender_…` |
| RF-01.3 | Consultar el negocio autenticado | `GET /tenant` | `DashboardAndSettingsTest` |
| RF-01.4 | Configurar nombre, logo, teléfono, horarios, zona y costo de envío | `PATCH /tenant` · columna **JSONB** `tenants.settings` · `UpdateTenantRequest` | `DashboardAndSettingsTest::test_el_admin_configura_…` |

### RF-02 Autenticación y autorización
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-02.1 | Registro de clientes por negocio | `POST /auth/register` (+ `X-Tenant`) | `AuthTest` |
| RF-02.2 | Login con JWT (access + refresh) | `POST /auth/login`, `/auth/refresh` · claims `tenant_id`, `role` | `AuthTest` |
| RF-02.3 | Cerrar sesión (invalidar token) | `POST /auth/logout` (blacklist) | `AuthTest` |
| RF-02.4 | Roles: admin, cocina, repartidor, cliente | `User::ROLES` + CHECK `users_role_check` en PostgreSQL | `PostgresRowLevelSecurityTest` |
| RF-02.5 | Middleware: validar JWT, extraer tenant y rol | `TenantMiddleware` + `auth:api` | `TenantIsolationTest` |
| RF-02.6 | Protección de rutas por rol (RBAC) | `RoleMiddleware` (`role:admin,cocina`) → 403 | `OrderStatusTest`, `CatalogTest` |

### RF-03 Catálogo
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-03.1 | CRUD de productos (admin) | `ProductController` | `CatalogTest` |
| RF-03.2 | Categorías por negocio | `CategoryController` | `CatalogTest` |
| RF-03.3 | Activar / desactivar productos | `PATCH /products/{id}/toggle` | `CatalogTest` |
| RF-03.4 | El cliente solo ve lo activo de su negocio | `ProductController@index` + `TenantScope` | `CatalogTest` |
| RF-03.5 | Etiquetas del menú (relación **N:M**, tabla puente) | `tags`, `product_tag`, `GET /products?tag=` | `TagsAndHealthTest` |
| RF-03.6 | Búsqueda sin distinguir mayúsculas | `ILIKE` de PostgreSQL | `TagsAndHealthTest` |

### RF-04 Flujo de pedidos (núcleo)
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-04.1 | Crear pedido (cliente) con validación de stock | `OrderService` (transacción + `FOR UPDATE`) | `OrderTest` |
| RF-04.2 | Consultar detalle | `GET /orders/{id}` | `OrderTest` |
| RF-04.3 | Listar según rol (cliente: suyos · cocina: pagados→en preparación · repartidor: listos y suyos · admin: todos) | `Order::scopeVisibleTo` | `OrderTest` |
| RF-04.4 | Máquina de estados `pendiente → pagado → confirmado → en_preparacion → listo → en_camino → entregado` / `cancelado` | `OrderStateMachine` + CHECK `orders_status_check` | `OrderStatusTest` |
| RF-04.5 | Validar transiciones según rol | `OrderStateMachine::actorMay` (403) / `assertCanTransition` (422) | `OrderStatusTest` |
| RF-04.6 | Historial de cambios (quién, cuándo, de qué a qué) | `order_status_histories` | `OrderStatusTest` |
| RF-04.7 | Avanzar flujo con un endpoint genérico | `PUT /orders/{id}/status` | `OrderStatusTest::test_el_endpoint_generico_…` |
| RF-04.8 | Cancelar pedidos sin pagar después de N minutos | `orders:expire-unpaid` (scheduler cada 5 min) | `QueueNotificationsTest::test_orders_expire_…` |

### RF-05 Clientes y direcciones
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-05.1 | Datos del cliente | `GET /auth/me` | `AuthTest` |
| RF-05.2 | Direcciones de entrega (una predeterminada) | `AddressController` + índice único parcial `addresses_one_default_per_user` | `AddressTest` |

### RF-06 Pagos
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-06.1 | Pagar con tarjeta (token), transferencia o efectivo | `POST /orders/{id}/pay` · `PaymentService` | `PaymentTest` |
| RF-06.2 | Pago rechazado no cambia el pedido y permite reintentar | 402 + pago `rechazado` | `PaymentTest` |
| RF-06.3 | Evitar cobros dobles | Índice único parcial `payments_one_active_per_order` → 409 | `PaymentTest` |
| RF-06.4 | Reembolso al cancelar un pedido pagado | `ProcessPaymentRefund` (cola `payments`) | `PaymentTest`, `QueueNotificationsTest` |
| RF-06.5 | Factura del pedido pagado | `GenerateOrderInvoice` (cola `invoices`) · `GET /orders/{id}/invoice` (200/202/409) | `PaymentTest` |

### RF-07 Notificaciones y eventos
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-07.1 | Evento al cambiar de estado | `OrderStatusChanged` (después del COMMIT) | `OrderStatusTest` |
| RF-07.2 | Notificación asíncrona al cliente (correo + app) | Listener en cola `SendOrderStatusNotification` → `OrderStatusUpdated` | `QueueNotificationsTest` |
| RF-07.3 | Leer y marcar notificaciones | `GET /notifications`, `PATCH /notifications/{id}/read` | `QueueNotificationsTest` |

### RF-08 Aislamiento de datos
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-08.1 | Toda consulta Eloquent filtrada por `tenant_id` | `TenantScope` + `BelongsToTenant` | `TenantIsolationTest` |
| RF-08.2 | Imposible acceder a otro tenant, ni por id directo | 404 + **Row Level Security** | `PostgresRowLevelSecurityTest` |

### RF-09 Dashboard
| ID | Requerimiento | Implementación | Prueba |
|----|---------------|----------------|--------|
| RF-09.1 | Métricas del día, serie de 7 días, tiempos promedio, top productos, pagos por método | `GET /dashboard` · `DashboardService` (SQL PostgreSQL, caché invalidable) | `DashboardAndSettingsTest` |

## 2. Requerimientos no funcionales

### RNF-01 Seguridad
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-01.1 | JWT firmado HS256 | `config/jwt.php` |
| RNF-01.2 | Expiración corta + refresh | `JWT_TTL=15`, `JWT_REFRESH_TTL` |
| RNF-01.3 | Middleware de tenant en todas las rutas | `TenantMiddleware` en el grupo `api` (prepend) |
| RNF-01.4 | Validación estricta de entrada | Form Requests |
| RNF-01.5 | Protección contra IDOR | `TenantScope` + `visibleTo` + RLS + `exists` con `tenant_id` en FKs |
| RNF-01.6 | Roles y permisos granulares | `RoleMiddleware` + `OrderStateMachine` |
| RNF-01.7 | Sin datos de tarjeta en el sistema | Solo `card_token`; se guardan los últimos 4 dígitos |
| RNF-01.8 | Rate limiting en login, registro, pedidos y pagos | `throttle:` en `routes/api.php` |

### RNF-02 Multitenancy
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-02.1 | Shared Database + Shared Schema con `tenant_id` | Todas las tablas de negocio |
| RNF-02.2 | Filtro automático en todas las consultas | Global Scope (capa 1) + RLS con `FORCE` (capa 2) |
| RNF-02.3 | Ningún tenant ve, modifica o inserta datos de otro | Políticas `USING` + `WITH CHECK` |

### RNF-03 Rendimiento y latencia
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-03.1 | Mitigar el cold start | OPcache, `optimize`, classmap, `app:warmup`, espera a PostgreSQL |
| RNF-03.2 | Colas para operaciones no críticas | Redis/database · colas `payments`, `notifications`, `invoices` · `after_commit` |
| RNF-03.3 | Eager loading para evitar N+1 | `with(...)` en controladores · aviso de lazy loading en el log |
| RNF-03.4 | Índices en `tenant_id` + filtros frecuentes | Índices compuestos + parciales |
| RNF-03.5 | Caché de configuración del tenant | `TenantResolver` |
| RNF-03.6 | Medir latencia | `Server-Timing`, `X-Response-Time`, log de consultas y peticiones lentas |
| RNF-03.7 | Conexiones reutilizables | `DB_PERSISTENT` |

### RNF-04 Mantenibilidad
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-04.1 | Capas Controller → Service → Model | `app/Services` |
| RNF-04.2 | Form Requests, API Resources, Events | `app/Http/Requests`, `app/Http/Resources`, `app/Events` |
| RNF-04.3 | Migraciones versionadas y reversibles | `database/migrations` (todas con `down()`) |
| RNF-04.4 | Documentación de endpoints | OpenAPI 3 + Swagger UI en `/docs` |
| RNF-04.5 | Inyección de dependencias | `PaymentGateway` (contrato) enlazado en el Service Container |
| RNF-04.6 | Pruebas automatizadas sobre el motor real | PHPUnit sobre PostgreSQL (`pedidosya_test`) |

### RNF-05 Disponibilidad y observabilidad
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-05.1 | Logs estructurados | `order.status_changed`, `payment.*`, `auth.login_failed`, `db.slow_query`, `http.slow_request` |
| RNF-05.2 | Excepciones centralizadas | `bootstrap/app.php` + excepciones que se renderizan solas |
| RNF-05.3 | Respuestas HTTP estandarizadas | 200/201/202/204/400/401/402/403/404/409/422/503 |
| RNF-05.4 | Sondas de salud | `/health` (liveness) y `/health/ready` (readiness) |
| RNF-05.5 | Reintentos de jobs | `tries` + `backoff` en cada job |

### RNF-06 Tecnológicos
| ID | Requerimiento | Implementación |
|----|---------------|----------------|
| RNF-06.1 | Laravel | Laravel 13 (PHP 8.4) |
| RNF-06.2 | **PostgreSQL** (obligatorio) | PostgreSQL 16 |
| RNF-06.3 | JWT | `php-open-source-saver/jwt-auth` |
| RNF-06.4 | Colas con Redis | Redis 7 (Docker) / `database` (local) |
| RNF-06.5 | API REST versionada | `/api/v1/...` |
| RNF-06.6 | Entorno reproducible | `docker-compose.yml` (PostgreSQL, Redis, PHP-FPM, Nginx, worker, scheduler) |
