<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders)
    {
    }

    /**
     * GET /orders?status=&per_page=&with_items=1
     * Cada rol ve únicamente lo que le corresponde (Order::visibleTo).
     * with_items=1 incluye los ítems de cada pedido en la misma consulta
     * (tablero de cocina del frontend, Sprint 7) sin caer en N+1.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'with_items' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        $query = Order::query()
            ->visibleTo($user)
            ->with(['customer:id,name,email', 'activePayment'])   // evita N+1 (RNF-03.3)
            ->withCount('items')
            ->when($request->boolean('with_items'), fn ($q) => $q->with('items'))
            ->when($request->query('status'), fn ($q, $status) => $q->where('orders.status', $status));

        // Cocina y reparto trabajan en orden de llegada (FIFO); cliente y admin ven lo más reciente primero
        $user->hasRole('cocina', 'repartidor')
            ? $query->orderBy('orders.created_at')->orderBy('orders.id')
            : $query->orderByDesc('orders.created_at')->orderByDesc('orders.id');

        return OrderResource::collection($query->paginate((int) $request->query('per_page', 15)));
    }

    /**
     * GET /orders/{order}
     * Un pedido que el usuario no puede ver responde 404 (no revela su existencia).
     */
    public function show(Request $request, int $order): OrderResource
    {
        $model = Order::query()
            ->visibleTo($request->user())
            ->with(['customer:id,name,email', 'items', 'histories.user:id,name', 'activePayment'])
            ->findOrFail($order);

        return new OrderResource($model);
    }

    /**
     * POST /orders  (solo cliente)
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create($request->user(), $request->validated());

        return (new OrderResource($order))->response()->setStatusCode(201);
    }
}
