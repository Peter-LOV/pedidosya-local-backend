# PedidosYa Local – Sprint 1: Fundación & Multitenancy

Este paquete contiene **únicamente los archivos del Sprint 1**.

## Contenido

```
app/
├── Models/Tenant.php
├── Models/User.php
├── Traits/BelongsToTenant.php
├── Scopes/TenantScope.php
└── Http/Middleware/TenantMiddleware.php

database/
├── migrations/
│   ├── 0001_01_01_000000_create_tenants_table.php
│   └── 0001_01_01_000001_create_users_table.php
└── seeders/
    ├── DatabaseSeeder.php
    └── TenantSeeder.php

routes/api.php
docs/
├── BOOTSTRAP_APP.md
└── COMMIT_MESSAGES.md

INSTRUCCIONES_SPRINT1.md   ← **Lee este archivo primero**
```

## Cómo usar este paquete

1. Crea un proyecto Laravel 11 con Sail:
   ```bash
   curl -s "https://laravel.build/pedidosya-local?with=mysql,redis" | bash
   ```

2. Copia los archivos de este ZIP dentro del proyecto (sobrescribe cuando sea necesario).

3. Sigue las instrucciones detalladas en `INSTRUCCIONES_SPRINT1.md`.

4. Usa los mensajes de commit de `docs/COMMIT_MESSAGES.md`.

---

**Siguiente sprint:** Autenticación & Autorización (JWT + Roles)
