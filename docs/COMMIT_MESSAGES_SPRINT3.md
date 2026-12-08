# Commits recomendados – Sprint 3

Ejecuta desde la raíz del proyecto, en PowerShell, **en este orden**.

---

## Commit 1 – Migraciones
```powershell
git add database/migrations/2026_12_05_000001_create_categories_table.php database/migrations/2026_12_05_000002_create_products_table.php
git commit -m "feat(database): crear migraciones de categories y products" -m "- Ambas tablas con tenant_id (FK con cascade) y soft deletes
- products: precio decimal(10,2), stock nullable y category_id nullable
- Índices compuestos por tenant_id para los filtros frecuentes"
```

## Commit 2 – Modelos
```powershell
git add app/Models/Category.php app/Models/Product.php
git commit -m "feat(models): crear modelos Category y Product" -m "- Usan BelongsToTenant y SoftDeletes
- Casts de precio (decimal:2), stock y is_active
- Product::hasStock() para validar disponibilidad en pedidos"
```

## Commit 3 – Resources
```powershell
git add app/Http/Resources/CategoryResource.php app/Http/Resources/ProductResource.php
git commit -m "feat(api): agregar API Resources de catálogo" -m "- Precio serializado con 2 decimales
- Categoría y conteo de productos solo cuando están cargados"
```

## Commit 4 – Form Requests
```powershell
git add app/Http/Requests/Category app/Http/Requests/Product
git commit -m "feat(validation): Form Requests de catálogo con reglas por tenant" -m "- Nombre de categoría único por tenant ignorando eliminadas
- category_id debe existir dentro del mismo tenant
- Validación de precio, stock, URL de imagen y estado"
```

## Commit 5 – Categorías
```powershell
git add app/Http/Controllers/Api/V1/CategoryController.php
git commit -m "feat(catalog): CRUD de categorías" -m "- Admin ve todas con products_count; el resto solo activas
- Toggle de estado y soft delete
- No se eliminan categorías con productos (409)"
```

## Commit 6 – Productos
```powershell
git add app/Http/Controllers/Api/V1/ProductController.php
git commit -m "feat(catalog): CRUD de productos con filtros y paginación" -m "- Filtros por categoría y búsqueda, per_page máximo 50
- Eager loading de categoría para evitar N+1
- Los no-admin solo ven productos activos"
```

## Commit 7 – Rutas
```powershell
git add routes/api.php
git commit -m "chore(api): registrar rutas del catálogo" -m "- Lectura para cualquier rol autenticado
- Escritura protegida con role:admin"
```

## Commit 8 – Seeders
```powershell
git add database/seeders
git commit -m "feat(seeders): catálogo de ejemplo para cada tenant" -m "- Categorías y productos para Pizza Roma, Burger House y Sushi Go
- Incluye productos inactivos y sin stock para pruebas
- Usa Tenancy::set() para validar el trait BelongsToTenant"
```

## Commit 9 – Pruebas
```powershell
git add tests
git commit -m "test(catalog): pruebas de catálogo y aislamiento entre tenants" -m "- CRUD y RBAC de categorías y productos
- Anti-IDOR: ver, editar y borrar recursos ajenos devuelve 404
- Rechazo de categorías de otro tenant e ignorado de tenant_id del body
- Visibilidad por rol, filtros, toggle y soft delete"
```

## Commit 10 – Documentación
```powershell
git add docs scripts
git commit -m "docs: documentación del Sprint 3 y script de pruebas de humo" -m "- Modelo de datos, reglas de negocio y endpoints del catálogo
- Script PowerShell smoke-sprint3.ps1"
```

## Comprobar y subir
```powershell
git status
git log --oneline
git push
```
