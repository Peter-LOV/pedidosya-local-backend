<?php

namespace App\Http\Resources;

use App\Services\OrderStateMachine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),

            // Acciones que ESTE usuario puede ejecutar ahora (el front solo muestra esos botones)
            'available_transitions' => $user
                ? array_map(
                    fn ($status) => $status->value,
                    app(OrderStateMachine::class)->availableTransitions($user, $this->resource)
                )
                : [],

            'subtotal' => $this->subtotal,
            'delivery_fee' => $this->delivery_fee,
            'total' => $this->total,
            'delivery_address' => $this->delivery_address,
            'delivery_phone' => $this->delivery_phone,
            'notes' => $this->notes,
            'courier_id' => $this->courier_id,
            'cancel_reason' => $this->cancel_reason,

            'paid' => $this->paid_at !== null,
            'payment' => new PaymentResource($this->whenLoaded('activePayment')),
            'invoice_available' => $this->invoice_path !== null,

            'timeline' => [
                'created_at' => $this->created_at?->toIso8601String(),
                'paid_at' => $this->paid_at?->toIso8601String(),
                'confirmed_at' => $this->confirmed_at?->toIso8601String(),
                'preparing_at' => $this->preparing_at?->toIso8601String(),
                'ready_at' => $this->ready_at?->toIso8601String(),
                'on_the_way_at' => $this->on_the_way_at?->toIso8601String(),
                'delivered_at' => $this->delivered_at?->toIso8601String(),
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            ],

            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'email' => $this->customer->email,
            ]),
            'items_count' => $this->whenCounted('items'),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'history' => OrderStatusHistoryResource::collection($this->whenLoaded('histories')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
