# Commits recomendados – Sprint 5

Rama: `sprint-5-maquina-estados`. Ejecuta en PowerShell, **en este orden**.

---

## Commit 1 – Migración
```powershell
git add database/migrations/2026_12_07_000001_add_state_tracking_to_orders_table.php app/Models/Order.php
git commit -m "feat(database): marcas de tiempo por estado y motivo de cancelación en orders" -m "- confirmed_at, preparing_at, ready_at, on_the_way_at, delivered_at, cancelled_at
- cancel_reason
- Migración reversible; Order castea las nuevas fechas"
```

## Commit 2 – Máquina de estados
```powershell
git add app/Services/OrderStateMachine.php app/Exceptions/InvalidOrderTransitionException.php
git commit -m "feat(orders): máquina de estados del pedido con reglas por rol" -m "- Transiciones permitidas desde cada estado
- Permisos por rol: cocina, repartidor, cliente y admin
- Cliente solo cancela lo suyo y en pendiente; cocina hasta en preparación
- Transición inválida responde 422 con los estados permitidos"
```

## Commit 3 – Evento
```powershell
git add app/Events
git commit -m "feat(events): evento OrderStatusChanged" -m "- Solo datos primitivos para poder procesarlo en colas sin contexto de tenant"
```

## Commit 4 – Servicio de transiciones
```powershell
git add app/Services/OrderStatusService.php
git commit -m "feat(orders): OrderStatusService para ejecutar cambios de estado" -m "- Bloqueo de fila para evitar transiciones concurrentes
- Historial automático y marcas de tiempo
- Asignación del repartidor al despachar
- Reposición de stock al cancelar
- Log estructurado y evento tras confirmar la transacción"
```

## Commit 5 – Form Requests
```powershell
git add app/Http/Requests/Order/OrderTransitionRequest.php app/Http/Requests/Order/CancelOrderRequest.php
git commit -m "feat(validation): requests de transición y cancelación" -m "- courier_id debe ser un repartidor del mismo tenant
- Motivo de cancelación obligatorio para el personal"
```

## Commit 6 – Controlador
```powershell
git add app/Http/Controllers/Api/V1/OrderStatusController.php
git commit -m "feat(orders): endpoints confirm, preparing, ready, on-the-way, delivered, cancel e historial" -m "- Un endpoint por acción
- Reutiliza Order::visibleTo: pedidos no visibles responden 404
- GET /orders/{id}/history"
```

## Commit 7 – Resource y rutas
```powershell
git add app/Http/Resources/OrderResource.php routes/api.php
git commit -m "feat(api): rutas de estado y acciones disponibles por rol" -m "- OrderResource expone timeline, courier_id, cancel_reason y available_transitions
- Rutas protegidas con role:admin,cocina y role:admin,repartidor"
```

## Commit 8 – Seeders
```powershell
git add database/seeders
git commit -m "feat(seeders): pedidos de ejemplo en todos los estados" -m "- 9 pedidos por tenant generados con los servicios reales
- Cubre pendiente, confirmado, preparación, listo, en camino, entregado y cancelado"
```

## Commit 9 – Pruebas
```powershell
git add tests
git commit -m "test(orders): pruebas de la máquina de estados" -m "- Flujo completo con historial y marcas de tiempo
- Saltos de estado, repeticiones y estados finales
- Permisos por rol y pedidos ajenos
- Cancelación con reposición de stock y motivo
- Evento disparado solo si la transición tiene éxito
- available_transitions según el rol"
```

## Commit 10 – Documentación
```powershell
git add docs scripts
git commit -m "docs: documentación del Sprint 5 y script de pruebas de humo" -m "- Diagrama de estados y matriz de permisos
- Decisiones de diseño y códigos de respuesta
- Script PowerShell smoke-sprint5.ps1"
```

## Subir e integrar
```powershell
git status
git log --oneline
git push -u origin sprint-5-maquina-estados
```
