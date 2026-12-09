<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'courier_id',
        'address_id',
        'code',
        'status',
        'subtotal',
        'delivery_fee',
        'total',
        'delivery_address',
        'delivery_phone',
        'notes',
    ];

    protected $casts = [
        'status' => OrderStatus::class,
        'subtotal' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total' => 'decimal:2',
        'confirmed_at' => 'datetime',
        'preparing_at' => 'datetime',
        'ready_at' => 'datetime',
        'on_the_way_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /* ---------------- Relaciones ---------------- */

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /* ---------------- Visibilidad por rol (RF-04.3) ---------------- */

    /**
     * Restringe la consulta a los pedidos que el usuario puede ver:
     *  - cliente     → solo los suyos
     *  - cocina      → pendiente / confirmado / en preparación
     *  - repartidor  → listo (pool sin asignar) + los en camino asignados a él
     *  - admin       → todos los del tenant
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            User::ROLE_ADMIN => $query,

            User::ROLE_CLIENTE => $query->where('orders.user_id', $user->id),

            User::ROLE_COCINA => $query->whereIn('orders.status', [
                OrderStatus::Pendiente->value,
                OrderStatus::Confirmado->value,
                OrderStatus::EnPreparacion->value,
            ]),

            User::ROLE_REPARTIDOR => $query->where(function (Builder $q) use ($user) {
                $q->where('orders.status', OrderStatus::Listo->value)
                    ->orWhere(function (Builder $q2) use ($user) {
                        $q2->where('orders.status', OrderStatus::EnCamino->value)
                            ->where('orders.courier_id', $user->id);
                    });
            }),

            default => $query->whereRaw('1 = 0'),
        };
    }
}
