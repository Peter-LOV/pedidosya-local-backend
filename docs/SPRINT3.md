# Sprint 3 – Catálogo de Productos

## Modelo de datos

```
tenants 1──* categories 1──* products
   │                            │
   └────────────────────────────┘   (tenant_id en ambas tablas)
```

| Tabla | Campos clave | Índices |
|---|---|---|
| `categories` | tenant_id, name, description, sort_order, is_active, soft deletes | (tenant_id, is_active), (tenant_id, name) |
| `products` | tenant_id, category_id (nullable), name, description, price decimal(10,2), stock (nullable), image_url, is_active, soft deletes | (tenant_id, is_active), (tenant_id, category_id), (tenant_id, name) |

- `stock = NULL` → sin control de stock · `stock = 0` → agotado. Se usará en el Sprint 4 (`Product::hasStock($qty)`).
- **Soft deletes**: los pedidos históricos podrán seguir referenciando productos eliminados.
- Los precios se serializan como **string con 2 decimales** (`"8.50"`) para evitar errores de coma flotante.

## Reglas de negocio

| Regla | Dónde |
|---|---|
| Solo `admin` crea/edita/elimina | `role:admin` en rutas |
| Otros roles solo leen y solo ven lo **activo** | `ProductController@index/show`, `CategoryController@index/show` |
| Nombre de categoría único por tenant (ignora eliminadas) | `StoreCategoryRequest` |
| `category_id` debe pertenecer al mismo tenant | `Rule::exists()->where('tenant_id', …)` |
| `tenant_id` del body se ignora | solo se usa `validated()` + trait `BelongsToTenant` |
| Categoría con productos no se puede eliminar | `CategoryController@destroy` → 409 |
| Recurso de otro tenant → 404 | `TenantScope` en el route model binding |

## Endpoints (prefijo `/api/v1`, requieren `Authorization: Bearer …`)

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| GET | `/categories` | Todos | Lista (admin: todas + `products_count`, filtro `?is_active=`) |
| GET | `/categories/{id}` | Todos | Detalle |
| POST | `/categories` | admin | Crear |
| PUT/PATCH | `/categories/{id}` | admin | Actualizar |
| PATCH | `/categories/{id}/toggle` | admin | Activar / desactivar |
| DELETE | `/categories/{id}` | admin | Eliminar (soft) |
| GET | `/products` | Todos | Lista paginada. Filtros: `category_id`, `search`, `is_active` (solo admin), `per_page` (máx. 50) |
| GET | `/products/{id}` | Todos | Detalle |
| POST | `/products` | admin | Crear |
| PUT/PATCH | `/products/{id}` | admin | Actualizar |
| PATCH | `/products/{id}/toggle` | admin | Activar / desactivar |
| DELETE | `/products/{id}` | admin | Eliminar (soft) |

### Ejemplo: crear producto

```http
POST /api/v1/products
Authorization: Bearer <token-admin>

{ "name": "Margarita", "price": 8.5, "stock": 10, "category_id": 1, "description": "Tomate y mozzarella" }
```
```json
{ "data": { "id": 12, "category_id": 1, "name": "Margarita", "price": "8.50", "stock": 10,
            "in_stock": true, "is_active": true, "category": { "id": 1, "name": "Pizzas", ... } } }
```

## Cobertura de requerimientos

| Requerimiento | Estado |
|---|---|
| RF-03.1 CRUD de productos (solo admin) | ✅ |
| RF-03.2 Categorías por tenant | ✅ |
| RF-03.3 Activar / desactivar productos | ✅ `toggle` |
| RF-03.4 Listar productos visibles al cliente | ✅ solo activos del tenant |
| RNF-01.4 Validación estricta | ✅ Form Requests tenant-aware |
| RNF-03.3 Eager loading (N+1) | ✅ `with('category')` |
| RNF-03.4 Índices por tenant_id + filtros | ✅ |
| RNF-04.2 API Resources | ✅ |
