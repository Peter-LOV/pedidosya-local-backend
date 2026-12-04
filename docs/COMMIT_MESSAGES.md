# Mensajes de Commit recomendados – Sprint 1

Copia y pega estos mensajes en orden. Son profesionales y explican el "por qué".

---

**Commit 1**
```
chore: inicializar proyecto Laravel 11 con Sail (MySQL + Redis)

- Se crea el proyecto base usando Laravel Sail
- Se configura docker-compose con MySQL 8 y Redis
- Se agrega .env.example con variables de entorno base
- Se prepara la estructura para arquitectura multitenant
```

**Commit 2**
```
feat(database): crear migración de tabla tenants

- Se agrega tabla tenants con campos: id, name, slug, domain, is_active, timestamps
- Se incluye soft deletes para poder suspender tenants
- Se crea índice único en slug y domain
```

**Commit 3**
```
feat(database): modificar tabla users para soporte multitenant

- Se agrega columna tenant_id (foreignId) a la tabla users
- Se relaciona users con tenants (onDelete cascade)
- Se mantiene email único por tenant (unique tenant_id + email)
- Se agrega columna role para RBAC básico
```

**Commit 4**
```
feat(models): crear modelo Tenant y actualizar modelo User

- Se crea App\Models\Tenant con relaciones y scopes
- Se actualiza User para pertenecer a un Tenant
- Se agregan fillable, casts y relaciones hasMany / belongsTo
- Se definen constantes de roles (admin, cocina, repartidor, cliente)
```

**Commit 5**
```
feat(multitenancy): implementar TenantScope y trait BelongsToTenant

- Se crea Global Scope TenantScope que filtra automáticamente por tenant_id
- Se crea trait BelongsToTenant para reutilizar en todos los modelos
- El trait aplica el scope y define la relación belongsTo Tenant
- Se asigna automáticamente tenant_id al crear registros si existe currentTenant
```

**Commit 6**
```
feat(middleware): crear TenantMiddleware

- Se crea middleware que extrae el tenant del usuario autenticado
- Se inyecta el tenant actual en el contenedor (app()->instance)
- Se prepara soporte para header X-Tenant (slug o id)
- Solo permite tenants activos
```

**Commit 7**
```
feat(seeders): crear TenantSeeder y datos de prueba

- Se crean 3 tenants de ejemplo (PizzaRoma, BurgerHouse, SushiGo)
- Se crean usuarios admin por cada tenant con contraseña "password"
- Se configura DatabaseSeeder para ejecutar todo en orden
- Se usa withoutGlobalScopes en el seeder para evitar problemas de contexto
```

**Commit 8**
```
chore: registrar middleware tenant y ajustar rutas API

- Se registra el alias 'tenant' en bootstrap/app.php
- Se agrega ruta de health check
- Se deja preparada la ruta /api/user protegida con auth + tenant
- Se documenta el orden correcto de middlewares
```

**Commit 9**
```
docs: agregar instrucciones del Sprint 1 y documentación de arquitectura

- Se documenta cómo funciona el aislamiento de datos
- Se explica el uso del trait BelongsToTenant y TenantScope
- Se agregan instrucciones de prueba del aislamiento con tinker
- Se deja checklist de criterios de aceptación
```
