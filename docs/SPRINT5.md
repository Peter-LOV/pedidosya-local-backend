# Sprint 5 – Máquina de Estados & Transiciones

## Diagrama

```
 pendiente ──► confirmado ──► en_preparacion ──► listo ──► en_camino ──► entregado
     │             │                │              │           │
     └─────────────┴────────────────┴──────────────┴───────────┴──► cancelado
```
`entregado` y `cancelado` son estados finales: no admiten más cambios.

## Quién puede hacer cada transición (RF-04.5)

| Hacia | admin | cocina | repartidor | cliente |
|---|:-:|:-:|:-:|:-:|
| confirmado | ✔ | ✔ | ✘ | ✘ |
| en_preparacion | ✔ | ✔ | ✘ | ✘ |
| listo | ✔ | ✔ | ✘ | ✘ |
| en_camino | ✔ (puede asignar `courier_id`) | ✘ | ✔ (se autoasigna) | ✘ |
| entregado | ✔ | ✘ | ✔ solo el que lo lleva | ✘ |
| cancelado | ✔ (motivo obligatorio) | ✔ hasta en_preparacion (motivo obligatorio) | ✘ | ✔ solo el suyo y solo en `pendiente` (motivo opcional) |

## Códigos de respuesta

| Código | Cuándo |
|---|---|
| 404 | El pedido no existe, es de otro tenant o **tu rol no puede verlo** |
| 403 | Tu rol no puede ejecutar esa acción (en la ruta o según el estado) |
| 422 | El flujo no permite esa transición, falta el motivo de cancelación o el `courier_id` es inválido |

El 422 de transición incluye `from`, `to` y `allowed` (los estados válidos desde el actual).

## Endpoints (prefijo `/api/v1`)

| Método | Ruta | Roles | Efecto |
|---|---|---|---|
| PATCH | `/orders/{id}/confirm` | admin, cocina | pendiente → confirmado |
| PATCH | `/orders/{id}/preparing` | admin, cocina | confirmado → en_preparacion |
| PATCH | `/orders/{id}/ready` | admin, cocina | en_preparacion → listo |
| PATCH | `/orders/{id}/on-the-way` | admin, repartidor | listo → en_camino (asigna repartidor) |
| PATCH | `/orders/{id}/delivered` | admin, repartidor | en_camino → entregado |
| PATCH | `/orders/{id}/cancel` | todos (la regla la decide la máquina) | cualquier estado previo a entregado → cancelado |
| GET | `/orders/{id}/history` | quien pueda ver el pedido | Quién, cuándo y de qué estado a cuál |

Cuerpo opcional: `{ "note": "..." }`. En `on-the-way` el admin puede enviar `{ "courier_id": 5 }`.
En `cancel`: `{ "reason": "..." }` (obligatorio para el personal).

El detalle de un pedido (`GET /orders/{id}`) ahora incluye `available_transitions`: las acciones que **ese usuario**
puede ejecutar en ese momento, para que el front solo muestre los botones válidos.

## Diseño

| Pieza | Responsabilidad |
|---|---|
| `OrderStateMachine` | Reglas puras: qué transiciones existen y qué rol puede cada una. No toca la BD |
| `OrderStatusService` | Ejecuta el cambio: bloqueo de fila, historial, marcas de tiempo, reposición de stock, log y evento |
| `OrderStatusController` | Un endpoint por acción; reutiliza `Order::visibleTo()` del Sprint 4 |
| `OrderStatusChanged` | Evento con **solo ids y strings** (RF-06.1) |
| `InvalidOrderTransitionException` | Se renderiza sola como 422 |

Decisiones importantes:

- **`lockForUpdate()`**: la fila del pedido se relee y bloquea dentro de la transacción. Si dos personas
  pulsan "confirmar" a la vez, solo una gana y la otra recibe 422.
- **Cancelar repone el stock** de los productos que lo controlan (aunque el producto se haya eliminado después).
- **El evento se emite después de confirmar la transacción**: si algo falla, no sale ninguna notificación fantasma.
- **El evento no lleva modelos Eloquent.** En el Sprint 6 los listeners correrán en colas, donde no hay tenant
  activo; un modelo con `TenantScope` no se podría rehidratar. Con ids, el job hace `Tenancy::set($tenant)` primero.
- **Un endpoint por acción** en lugar de un `PATCH status` genérico: más fácil de documentar, de proteger por rol
  y de auditar.

## Migración

`add_state_tracking_to_orders_table` agrega `confirmed_at`, `preparing_at`, `ready_at`, `on_the_way_at`,
`delivered_at`, `cancelled_at` y `cancel_reason` (reversible con `migrate:rollback`).

## Datos de prueba

El seeder crea **9 pedidos por tenant** en distintos estados usando los servicios reales:
2 pendientes · 1 confirmado · 1 en preparación · 1 listo · 1 en camino · 2 entregados · 1 cancelado.

## Cobertura de requerimientos

| Requerimiento | Estado |
|---|---|
| RF-04.4 Máquina de estados | ✅ |
| RF-04.5 Transiciones validadas según rol | ✅ |
| RF-04.6 Historial (quién, cuándo, de qué a qué) | ✅ |
| RF-06.1 Evento al cambiar de estado | ✅ `OrderStatusChanged` |
| RNF-05.1 Logs estructurados de cambios de estado | ✅ `order.status_changed` |
| RNF-04.3 Migraciones reversibles | ✅ |
