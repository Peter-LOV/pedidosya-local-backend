# Sprint 4 – Núcleo de Pedidos (Parte 1)

## Modelo de datos

```
tenants ─┬─< users ─┬─< addresses
         │          └─< orders >─┬─< order_items >── products
         │                       └─< order_status_histories
         └─ (tenant_id en TODAS las tablas)
```

| Tabla | Campos clave |
|---|---|
| `addresses` | tenant_id, user_id, label, address_line, reference, phone, is_default |
| `orders` | tenant_id, user_id (cliente), courier_id (repartidor), address_id, **code** (único por tenant), **status**, subtotal, delivery_fee, total, delivery_address (snapshot), delivery_phone, notes |
| `order_items` | order_id, product_id, **product_name** y **unit_price** (snapshot), quantity, line_total |
| `order_status_histories` | order_id, from_status, to_status, changed_by, note, created_at |

Índices: `(tenant_id, status)`, `(tenant_id, user_id)`, `(tenant_id, courier_id)`, único `(tenant_id, code)`.

## Reglas de negocio

| Regla | Dónde |
|---|---|
| Solo el **cliente** crea pedidos | `role:cliente` en la ruta |
| La dirección debe ser **del propio cliente** | `StoreOrderRequest` (`Rule::exists` con tenant_id + user_id) |
| Productos del **mismo tenant, activos y no eliminados** | `StoreOrderRequest` |
| No se repite un producto en el mismo pedido | regla `distinct` |
| Stock suficiente (si el producto lo controla) | `OrderService::assertAvailable` → 422 con `items.N.quantity` |
| Todo es **atómico**: si algo falla no queda pedido, ni ítems, ni stock descontado | `DB::transaction` |
| Sin sobreventa en concurrencia | `lockForUpdate()` sobre los productos |
| El pedido guarda **nombre y precio** de cada producto | snapshot en `order_items` |
| Totales calculados en **centavos** | `OrderService::toCents` |
| Estado inicial `pendiente` + primera fila de historial | `OrderService::create` |
| Un pedido que no puedes ver responde **404** (no 403) | `Order::visibleTo()` + `findOrFail` |

### Visibilidad por rol (RF-04.3)

| Rol | Ve |
|---|---|
| cliente | solo sus pedidos (todos los estados) |
| cocina | pendiente, confirmado y en_preparacion (orden de llegada) |
| repartidor | `listo` (pool sin asignar) + los `en_camino` asignados a él |
| admin | todos los del tenant |

## Endpoints (prefijo `/api/v1`)

| Método | Ruta | Acceso | Descripción |
|---|---|---|---|
| GET | `/addresses` | cliente | Mis direcciones (predeterminada primero) |
| POST | `/addresses` | cliente | Crear (la primera es predeterminada) |
| GET | `/addresses/{id}` | cliente | Detalle (ajena → 404) |
| PUT/PATCH | `/addresses/{id}` | cliente | Actualizar |
| DELETE | `/addresses/{id}` | cliente | Eliminar |
| POST | `/orders` | cliente | Crear pedido |
| GET | `/orders` | todos | Lista paginada según rol. Filtros: `status`, `per_page` (máx. 50) |
| GET | `/orders/{id}` | todos | Detalle con ítems, cliente e historial |

### Ejemplo: crear pedido

```http
POST /api/v1/orders
Authorization: Bearer <token-cliente>

{
  "address_id": 1,
  "notes": "Sin cebolla",
  "items": [
    { "product_id": 3, "quantity": 2 },
    { "product_id": 7, "quantity": 1, "notes": "Bien frío" }
  ]
}
```
```json
{ "data": { "id": 12, "code": "PD-K4Q9ZT", "status": "pendiente", "status_label": "Pendiente",
            "subtotal": "19.00", "delivery_fee": "0.00", "total": "19.00",
            "items": [ ... ], "history": [ { "from_status": null, "to_status": "pendiente", ... } ] } }
```

### Configuración

`ORDER_DELIVERY_FEE` (en `.env`) define un costo de envío fijo. Por defecto `0`.

## Cobertura de requerimientos

| Requerimiento | Estado |
|---|---|
| RF-04.1 Crear pedido (cliente) | ✅ |
| RF-04.2 Consultar detalle | ✅ |
| RF-04.3 Listar según rol | ✅ |
| RF-04.6 Historial de estados (registro inicial) | ✅ (las transiciones llegan en el Sprint 5) |
| RF-05.2 Direcciones de entrega del cliente | ✅ |
| RF-07.2 Sin acceso a datos de otro tenant | ✅ 404 |
| RNF-03.3 Eager loading | ✅ `with('customer')`, `withCount('items')` |
| RNF-03.4 Índices por tenant + filtros | ✅ |
| RNF-04.1 Capas Controller → Service → Model | ✅ `OrderService` |
