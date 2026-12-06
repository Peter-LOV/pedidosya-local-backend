# Commits recomendados – Sprint 2

Ejecuta desde la raíz del proyecto, en PowerShell, **en este orden**.
Antes: `git status` para ver los archivos modificados.

---

## Commit 1 – JWT
```powershell
git add composer.json composer.lock config/jwt.php config/auth.php .env.example
git commit -m "chore(auth): instalar php-open-source-saver/jwt-auth y guard api" -m "- Se instala la librería JWT compatible con Laravel 11
- Se publica config/jwt.php
- Se define el guard api con driver jwt como guard por defecto
- Se documentan JWT_TTL, JWT_REFRESH_TTL y JWT_BLACKLIST_GRACE_PERIOD en .env.example"
```

## Commit 2 – Scope estricto
```powershell
git add app/Support app/Exceptions app/Scopes app/Traits
git commit -m "feat(multitenancy): TenantScope estricto y clase Tenancy" -m "- Se crea Tenancy como punto único del tenant actual
- TenantScope lanza TenantNotResolvedException si no hay contexto (fail-closed)
- El scope usa hasUser() para evitar recursión al autenticar con JWT
- BelongsToTenant asigna tenant_id usando Tenancy"
```

## Commit 3 – User JWT
```powershell
git add app/Models/User.php
git commit -m "feat(auth): User implementa JWTSubject y helpers de rol" -m "- Se agregan claims tenant_id y role al token
- Se agregan constantes ROLES, hasRole() e isAdmin()"
```

## Commit 4 – TenantMiddleware
```powershell
git add app/Http/Middleware/TenantMiddleware.php
git commit -m "feat(middleware): TenantMiddleware resuelve tenant desde JWT o X-Tenant" -m "- Prioriza el claim tenant_id del token
- Responde 403 si token y X-Tenant no coinciden
- Responde 403 si el tenant está suspendido y 404 si no existe
- Limpia el contexto al terminar la petición"
```

## Commit 5 – RoleMiddleware
```powershell
git add app/Http/Middleware/RoleMiddleware.php
git commit -m "feat(middleware): RoleMiddleware para control de acceso por rol (RBAC)" -m "- Uso: middleware('role:admin,cocina')
- Responde 401 sin usuario y 403 con rol insuficiente"
```

## Commit 6 – Autenticación
```powershell
git add app/Http/Controllers/Api/V1/AuthController.php app/Http/Requests/Auth app/Http/Resources/UserResource.php
git commit -m "feat(auth): registro, login, refresh, logout y perfil con JWT" -m "- Auto-registro siempre con rol cliente
- Login con log de intentos fallidos
- Refresh acepta tokens vencidos dentro de JWT_REFRESH_TTL
- Logout invalida el token (lista negra)"
```

## Commit 7 – Tenants
```powershell
git add app/Http/Controllers/Api/V1/TenantController.php app/Http/Requests/Tenant app/Http/Resources/TenantResource.php
git commit -m "feat(tenants): registro de negocios y consulta del tenant actual" -m "- POST /tenants/register crea tenant + admin en una transacción
- GET /tenant devuelve el negocio autenticado
- Slug único autogenerado si no se envía"
```

## Commit 8 – Usuarios
```powershell
git add app/Http/Controllers/Api/V1/UserController.php app/Http/Requests/User
git commit -m "feat(users): gestión de usuarios del tenant por el administrador" -m "- Listado paginado con filtro por rol, alta, detalle y actualización
- tenant_id nunca se acepta desde la petición
- Un usuario de otro tenant devuelve 404 (protección IDOR)
- El admin no puede quitarse su propio rol"
```

## Commit 9 – Bootstrap y rutas
```powershell
git add bootstrap/app.php routes/api.php
git commit -m "chore(api): registrar middlewares, errores JSON y rutas v1" -m "- TenantMiddleware en prepend del grupo api
- Alias role para RBAC
- La API siempre responde JSON; TenantNotResolvedException devuelve 400
- Rutas versionadas bajo /api/v1 con throttling en auth"
```

## Commit 10 – Seeders
```powershell
git add database/seeders
git commit -m "feat(seeders): un usuario por rol en cada tenant de prueba" -m "- admin, cocina, repartidor y cliente por tenant
- Contraseña de desarrollo: password"
```

## Commit 11 – Pruebas
```powershell
git add tests
git commit -m "test(auth): pruebas de autenticación y aislamiento multitenant" -m "- Login, tenant suspendido, token cruzado, logout y registro
- Scope fail-closed y filtrado por tenant
- IDOR: ver y modificar usuarios de otro tenant devuelve 404
- RBAC: cliente no puede listar usuarios"
```

## Commit 12 – Documentación
```powershell
git add docs scripts
git commit -m "docs: documentación del Sprint 2 y script de pruebas de humo" -m "- Arquitectura de autenticación y tabla de endpoints
- Cobertura de requerimientos
- Script PowerShell smoke-sprint2.ps1"
```

## Comprobar y subir
```powershell
git status      # working tree clean
git log --oneline
git push
```
