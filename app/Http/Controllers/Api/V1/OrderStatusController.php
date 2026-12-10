<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\OrderTransitionRequest;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\OrderStatusHistoryResource;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Cambios de estado del pedido. Cada acción es un endpoint explícito
 * (más claro y seguro que un PATCH genérico con el estado en el body).
 *
 * Orden de respuestas de error:
 *   404 pedido inexistente / de otro tenant / que el rol no puede ver
 *   403 el rol no puede hacer esta acción (middleware de ruta o OrderStateMachine)
 *   422 el flujo no permite esa transición o falta el motivo
 */
class OrderStatusController extends Controller
{
    public function __construct(private readonly OrderStatusService $service)
    {
    }

    public function confirm(OrderTransitionRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::Confirmado);
    }

    public function preparing(OrderTransitionRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::EnPreparacion);
    }

    public function ready(OrderTransitionRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::Listo);
    }

    public function onTheWay(OrderTransitionRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::EnCamino);
    }

    public function delivered(OrderTransitionRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::Entregado);
    }

    public function cancel(CancelOrderRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::Cancelado);
    }

    /**
     * PUT /orders/{order}/status  {"status": "en_preparacion", "note": "..."}
     *
     * "Avanzar flujo" genérico (diseño RESTful visto en clase). Aplica EXACTAMENTE
     * las mismas reglas que los endpoints explícitos: el rol lo valida
     * OrderStateMachine (403) y el flujo también (422).
     */
    public function update(UpdateOrderStatusRequest $request, int $order): OrderResource
    {
        return $this->move($request, $order, OrderStatus::from($request->validated('status')));
    }

    /**
     * GET /orders/{order}/history  (RF-04.6)
     */
    public function history(Request $request, int $order): AnonymousResourceCollection
    {
        $model = Order::query()->visibleTo($request->user())->findOrFail($order);

        return OrderStatusHistoryResource::collection(
            $model->histories()->with('user:id,name')->get()
        );
    }

    private function move(FormRequest $request, int $orderId, OrderStatus $to): OrderResource
    {
        $user = $request->user();

        $order = Order::query()->visibleTo($user)->findOrFail($orderId);

        $updated = $this->service->transition($order, $to, $user, [
            'note' => $request->input('note'),
            'reason' => $request->input('reason'),
            'courier_id' => $request->input('courier_id'),
        ]);

        return new OrderResource($updated);
    }
}
