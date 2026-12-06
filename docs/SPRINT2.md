# Sprint 2 – Autenticación & Autorización

## Resumen de arquitectura

```
Petición HTTP
   │
   ▼
TenantMiddleware (grupo api, PREPEND)      ← resuelve el tenant ANTES de autenticar
   │   1) claim tenant_id del JWT
   │   2) header X-Tenant (slug o id)       → Tenancy::set($tenant)
   ▼
auth:api (guard JWT)                        ← carga al User (TenantScope ya tiene contexto)
   ▼
role:admin,...  (RoleMiddleware)            ← RBAC con el rol guardado en BD
   ▼
Controller → Form Request → Resource
```

### Decisiones de diseño

| Decisión | Motivo |
|---|---|
| `php-open-source-saver/jwt-auth` | Fork mantenido de tymon/jwt-auth; compatible con Laravel 11 |
| TenantMiddleware en **prepend** del grupo `api` | Laravel ordena `auth` antes del resto de middlewares; así el tenant siempre existe antes de cargar al usuario |
| `TenantScope` **fail-closed** | Sin contexto lanza `TenantNotResolvedException` (HTTP 400) en vez de devolver datos de todos los tenants |
| El scope usa `guard->hasUser()` y no `auth()->check()` | `check()` dispararía una consulta de `User` → el scope otra vez → recursión infinita |
| Rol en el JWT solo informativo | La autorización lee `users.role` de la BD: un cambio de rol surte efecto al instante |
| Email único **por tenant** | Un mismo correo puede ser cliente en varios restaurantes |
| `Tenancy::forget()` al inicio y en `terminate()` | Evita contextos pegados en tests / Octane |

### Claims del token

```json
{ "sub": 3, "tenant_id": 1, "role": "admin", "iat": ..., "exp": ..., "jti": "..." }
```

## Endpoints (prefijo `/api/v1`)

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| GET | `/health` | Público | Estado de la API |
| POST | `/tenants/register` | Público | Crea negocio + admin, devuelve token |
| POST | `/auth/register` | Público + `X-Tenant` | Auto-registro (siempre rol `cliente`) |
| POST | `/auth/login` | Público + `X-Tenant` | Devuelve `access_token` |
| POST | `/auth/refresh` | Token (puede estar vencido) | Nuevo token; invalida el anterior |
| POST | `/auth/logout` | Autenticado | Invalida el token |
| GET | `/auth/me` | Autenticado | Usuario + tenant |
| GET | `/tenant` | Autenticado | Datos del negocio actual |
| GET | `/users` | admin | Lista usuarios del tenant (`?role=cocina`) |
| POST | `/users` | admin | Crea usuario con cualquier rol |
| GET | `/users/{id}` | admin | Detalle (otro tenant → 404) |
| PATCH | `/users/{id}` | admin | Actualiza nombre / email / password / rol |

### Cabeceras

```
Accept: application/json
X-Tenant: pizza-roma              (login, registro; opcional con token)
Authorization: Bearer <token>
```

### Códigos de respuesta

| Código | Cuándo |
|---|---|
| 400 | No se pudo identificar el tenant |
| 401 | Sin token, token inválido/expirado/en lista negra, credenciales incorrectas |
| 403 | Rol insuficiente, tenant suspendido o token de otro tenant |
| 404 | Tenant inexistente, o recurso de otro tenant (anti-IDOR) |
| 422 | Validación |
| 429 | Demasiados intentos (throttle) |

## Cobertura de requerimientos

| Requerimiento | Estado |
|---|---|
| RF-01.1 Registrar tenant | ✅ `/tenants/register` |
| RF-01.3 Consultar tenant autenticado | ✅ `/tenant` |
| RF-02.1 Registro de usuarios por tenant | ✅ auto-registro cliente + alta por admin |
| RF-02.2 Login con JWT (access + refresh) | ✅ |
| RF-02.3 Logout con invalidación | ✅ lista negra |
| RF-02.4 Roles por tenant | ✅ admin, cocina, repartidor, cliente |
| RF-02.5 Middleware JWT + tenant + rol | ✅ |
| RF-02.6 RBAC en rutas | ✅ `role:` |
| RF-07.1 / 07.2 Aislamiento / anti-IDOR | ✅ scope estricto + 404 |
| RNF-01.1/01.2 JWT firmado, expiración corta + refresh | ✅ HS256, 15 min / 14 días |
| RNF-01.4 Validación estricta | ✅ Form Requests |
| RNF-05.1 Logs de errores de autenticación | ✅ `auth.login_failed` |
| RNF-05.3 Respuestas estandarizadas | ✅ JSON en toda la API |
| RNF-06.5 API versionada | ✅ `/api/v1` |

Pendiente para sprints siguientes: RF-01.2 (activar/suspender tenant desde API) y RF-01.4
(configuración ampliada del negocio) se abordarán junto al dashboard / refinamiento.
