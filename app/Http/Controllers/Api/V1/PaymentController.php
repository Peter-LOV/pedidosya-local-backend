<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\PayOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentResource;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments)
    {
    }

    /**
     * POST /orders/{order}/pay   (cliente dueño del pedido, o admin registrando un cobro)
     *
     *  200 → pago aprobado, el pedido pasa a "pagado"
     *  402 → pago rechazado por la pasarela (el pedido sigue pendiente; puede reintentar)
     *  409 → ya pagado / pago en curso       422 → estado no pagable
     *  503 → la pasarela falló (reintentable)
     */
    public function pay(PayOrderRequest $request, int $order): JsonResponse
    {
        $user = $request->user();
        $model = Order::query()->visibleTo($user)->findOrFail($order);

        [$payment, $updated] = $this->payments->pay(
            $model,
            $user,
            PaymentMethod::from($request->validated('method')),
            $request->safe()->only(['card_token', 'reference'])
        );

        if ($payment->status === PaymentStatus::Rechazado) {
            return response()->json([
                'message' => $payment->failure_reason ?? 'El pago fue rechazado.',
                'payment' => (new PaymentResource($payment))->resolve(),
            ], 402);
        }

        $updated->loadMissing(['customer:id,name,email', 'items', 'histories.user:id,name', 'activePayment']);

        return response()->json([
            'message' => 'Pago aprobado.',
            'payment' => (new PaymentResource($payment))->resolve(),
            'data' => (new OrderResource($updated))->resolve($request),
        ]);
    }

    /**
     * GET /orders/{order}/payments  (intentos de pago del pedido)
     */
    public function index(Request $request, int $order): AnonymousResourceCollection
    {
        $model = Order::query()->visibleTo($request->user())->findOrFail($order);

        return PaymentResource::collection($model->payments()->get());
    }
}
