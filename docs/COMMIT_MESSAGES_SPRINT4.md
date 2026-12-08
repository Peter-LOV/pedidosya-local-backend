# Commits recomendados – Sprint 4

Rama: `sprint-4-pedidos`. Ejecuta en PowerShell, **en este orden**.

---

## Commit 1 – Migraciones
```powershell
git add database/migrations/2026_12_06_000001_create_addresses_table.php database/migrations/2026_12_06_000002_create_orders_table.php database/migrations/2026_12_06_000003_create_order_items_table.php database/migrations/2026_12_06_000004_create_order_status_histories_table.php
git commit -m "feat(database): crear tablas addresses, orders, order_items y order_status_histories" -m "- Todas con tenant_id y FK con cascade
- orders: code único por tenant, snapshot de dirección y courier_id
- order_items guarda nombre y precio del producto al momento de la compra
- Índices compuestos por tenant_id para status, cliente y repartidor"
```

## Commit 2 – Enum de estados
```powershell
git add app/Enums
git commit -m "feat(orders): enum OrderStatus con los estados del pedido" -m "- pendiente, confirmado, en_preparacion, listo, en_camino, entregado, cancelado
- Etiquetas en español y detección de estados finales"
```

## Commit 3 – Modelos
```powershell
git add app/Models/Address.php app/Models/Order.php app/Models/OrderItem.php app/Models/OrderStatusHistory.php
git commit -m "feat(models): crear Address, Order, OrderItem y OrderStatusHistory" -m "- Todos usan BelongsToTenant
- Order castea status al enum y expone el scope visibleTo(user)
- Visibilidad por rol: cliente, cocina, repartidor y admin"
```

## Commit 4 – Servicio de pedidos
```powershell
git add app/Services config/orders.php
git commit -m "feat(orders): OrderService para crear pedidos de forma atómica" -m "- Transacción con lockForUpdate para evitar sobreventa
- Validación de disponibilidad y stock con errores por ítem
- Totales en centavos y snapshot de nombre y precio
- Descuenta stock, registra historial inicial y log estructurado
- Costo de envío configurable con ORDER_DELIVERY_FEE"
```

## Commit 5 – Form Requests
```powershell
git add app/Http/Requests/Address app/Http/Requests/Order
git commit -m "feat(validation): Form Requests de direcciones y pedidos" -m "- La dirección debe pertenecer al cliente y al tenant
- Productos del tenant, activos y no repetidos
- Cantidades entre 1 y 99, máximo 50 ítems"
```

## Commit 6 – Resources
```powershell
git add app/Http/Resources
git commit -m "feat(api): API Resources de pedidos y direcciones" -m "- Pedido con ítems, cliente e historial cuando están cargados
- Importes serializados como string con 2 decimales"
```

## Commit 7 – Direcciones
```powershell
git add app/Http/Controllers/Api/V1/AddressController.php
git commit -m "feat(addresses): libreta de direcciones del cliente" -m "- CRUD limitado a las direcciones del usuario autenticado
- La primera dirección es predeterminada y solo una puede serlo
- Direcciones ajenas responden 404"
```

## Commit 8 – Pedidos
```powershell
git add app/Http/Controllers/Api/V1/OrderController.php routes/api.php
git commit -m "feat(orders): crear, listar y consultar pedidos según el rol" -m "- POST /orders solo para clientes
- Listado paginado con filtro por estado y eager loading
- Cocina y reparto en orden de llegada
- Pedidos no visibles responden 404"
```

## Commit 9 – Seeders
```powershell
git add database/seeders
git commit -m "feat(seeders): direcciones y pedidos de ejemplo" -m "- Cada tenant recibe una dirección y dos pedidos pendientes
- Los pedidos se crean con OrderService para probar la lógica real"
```

## Commit 10 – Pruebas
```powershell
git add tests
git commit -m "test(orders): pruebas de pedidos, direcciones y visibilidad por rol" -m "- Totales, envío, snapshot de precio y descuento de stock
- Rollback ante stock insuficiente, producto inactivo o de otro tenant
- Visibilidad de cliente, cocina, repartidor y admin
- Aislamiento entre tenants y entre clientes"
```

## Commit 11 – Documentación
```powershell
git add docs scripts
git commit -m "docs: documentación del Sprint 4 y script de pruebas de humo" -m "- Modelo de datos, reglas de negocio y endpoints
- Script PowerShell smoke-sprint4.ps1"
```

## Subir e integrar
```powershell
git status
git log --oneline
git push -u origin sprint-4-pedidos
```
