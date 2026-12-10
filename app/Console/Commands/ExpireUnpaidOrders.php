<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\OrderStatusService;
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Throwable;

/**
 * php artisan orders:expire-unpaid [--minutes=30]
 *
 * Cancela los pedidos que siguen "pendientes" (sin pago) después de N minutos
 * y repone su stock. Corre cada 5 minutos con el scheduler (routes/console.php).
 *
 * Usa el índice parcial orders_pending_created_idx (WHERE status = 'pendiente'),
 * así la búsqueda no recorre la tabla completa de pedidos.
 */
class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid {--minutes= : Minutos sin pago antes de cancelar}';

    protected $description = 'Cancela los pedidos pendientes de pago que superaron el tiempo límite';

    public function handle(OrderStatusService $status): int
    {
        $minutes = (int) ($this->option('minutes') ?? config('orders.unpaid_ttl_minutes', 30));
        $limit = now()->subMinutes($minutes);

        $expired = 0;

        // Sin contexto de tenant: el comando del sistema recorre todos los negocios
        Order::withoutGlobalScopes()
            ->where('status', OrderStatus::Pendiente->value)
            ->where('created_at', '<', $limit)
            ->select(['id', 'tenant_id'])
            ->chunkById(200, function ($orders) use ($status, $minutes, &$expired) {
                $tenants = Tenant::query()->whereIn('id', $orders->pluck('tenant_id')->unique())->get()->keyBy('id');

                foreach ($orders as $row) {
                    $tenant = $tenants->get($row->tenant_id);

                    if (! $tenant) {
                        continue;
                    }

                    try {
                        Tenancy::run($tenant, function () use ($row, $status, $minutes) {
                            $order = Order::query()->findOrFail($row->id);
                            $status->transition($order, OrderStatus::Cancelado, null, [
                                'reason' => "Cancelado automáticamente: sin pago después de {$minutes} minutos.",
                            ]);
                        });
                        $expired++;
                    } catch (Throwable $e) {
                        // Si el cliente pagó justo ahora, la transición falla (422): se ignora
                        $this->warn("Pedido {$row->id}: {$e->getMessage()}");
                    }
                }
            });

        $this->info("Pedidos cancelados por falta de pago: {$expired}");

        return self::SUCCESS;
    }
}
