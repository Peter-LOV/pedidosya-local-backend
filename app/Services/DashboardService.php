<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Métricas básicas por tenant (RF dashboard).
 *
 * Usa funciones propias de PostgreSQL para resolver todo en pocas consultas:
 *   - agregados con FILTER (WHERE ...)  → varios conteos en una sola pasada,
 *   - generate_series                    → días sin ventas aparecen con 0,
 *   - aritmética de intervalos/EXTRACT   → tiempos promedio de cocina y entrega.
 *
 * Son consultas del Query Builder (no Eloquent), así que el TenantScope NO
 * aplica: por eso cada consulta filtra tenant_id explícitamente y, además,
 * Row Level Security lo garantiza en la base de datos.
 *
 * El resultado se cachea DASHBOARD_CACHE_TTL segundos y se invalida al crear
 * un pedido o cambiar su estado (listener FlushTenantDashboard).
 */
class DashboardService
{
    /** Estados que cuentan como venta (pagados y no cancelados) */
    private const SOLD = "('pagado','confirmado','en_preparacion','listo','en_camino','entregado')";

    public static function cacheKey(int $tenantId): string
    {
        return "tenant:{$tenantId}:dashboard";
    }

    public static function flush(int $tenantId): void
    {
        Cache::forget(self::cacheKey($tenantId));
    }

    public function forTenant(int $tenantId): array
    {
        return Cache::remember(
            self::cacheKey($tenantId),
            (int) config('orders.dashboard_cache_ttl', 60),
            fn () => $this->compute($tenantId)
        );
    }

    public function compute(int $tenantId): array
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $weekStart = $today->subDays(6);
        $monthStart = $today->subDays(29);

        return [
            'generated_at' => $now->toIso8601String(),
            'today' => $this->summary($tenantId, $today),
            'today_by_status' => $this->byStatus($tenantId, $today),
            'last_7_days' => $this->dailySeries($tenantId, $weekStart, $today),
            'times_last_7_days' => $this->averageTimes($tenantId, $weekStart),
            'top_products_30_days' => $this->topProducts($tenantId, $monthStart),
            'payments_30_days' => $this->paymentsByMethod($tenantId, $monthStart),
        ];
    }

    private function summary(int $tenantId, CarbonImmutable $from): array
    {
        $row = DB::selectOne(
            'SELECT count(*) AS orders,
                    count(*) FILTER (WHERE status = \'cancelado\') AS cancelled,
                    count(*) FILTER (WHERE status = \'pendiente\') AS awaiting_payment,
                    coalesce(sum(total) FILTER (WHERE status IN ' . self::SOLD . '), 0) AS revenue,
                    coalesce(round(avg(total) FILTER (WHERE status IN ' . self::SOLD . '), 2), 0) AS avg_ticket
               FROM orders
              WHERE tenant_id = ? AND created_at >= ?',
            [$tenantId, $from]
        );

        return [
            'orders' => (int) $row->orders,
            'cancelled' => (int) $row->cancelled,
            'awaiting_payment' => (int) $row->awaiting_payment,
            'revenue' => number_format((float) $row->revenue, 2, '.', ''),
            'avg_ticket' => number_format((float) $row->avg_ticket, 2, '.', ''),
        ];
    }

    private function byStatus(int $tenantId, CarbonImmutable $from): array
    {
        return DB::table('orders')
            ->selectRaw('status, count(*) AS total')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $from)
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    private function dailySeries(int $tenantId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = DB::select(
            'SELECT CAST(d AS date) AS day,
                    count(o.id) AS orders,
                    coalesce(sum(o.total) FILTER (WHERE o.status IN ' . self::SOLD . '), 0) AS revenue
               FROM generate_series(CAST(? AS date), CAST(? AS date), interval \'1 day\') AS d
               LEFT JOIN orders o
                      ON o.tenant_id = ?
                     AND o.created_at >= d
                     AND o.created_at < d + interval \'1 day\'
              GROUP BY d
              ORDER BY d',
            [$from->toDateString(), $to->toDateString(), $tenantId]
        );

        return array_map(fn ($r) => [
            'day' => $r->day,
            'orders' => (int) $r->orders,
            'revenue' => number_format((float) $r->revenue, 2, '.', ''),
        ], $rows);
    }

    private function averageTimes(int $tenantId, CarbonImmutable $from): array
    {
        $row = DB::selectOne(
            'SELECT round(CAST(avg(extract(epoch FROM ready_at - confirmed_at)) / 60 AS numeric), 1) AS kitchen_minutes,
                    round(CAST(avg(extract(epoch FROM delivered_at - on_the_way_at)) / 60 AS numeric), 1) AS delivery_minutes,
                    round(CAST(avg(extract(epoch FROM delivered_at - paid_at)) / 60 AS numeric), 1) AS total_minutes
               FROM orders
              WHERE tenant_id = ? AND created_at >= ?',
            [$tenantId, $from]
        );

        return [
            'kitchen_minutes' => $row->kitchen_minutes !== null ? (float) $row->kitchen_minutes : null,
            'delivery_minutes' => $row->delivery_minutes !== null ? (float) $row->delivery_minutes : null,
            'paid_to_delivered_minutes' => $row->total_minutes !== null ? (float) $row->total_minutes : null,
        ];
    }

    private function topProducts(int $tenantId, CarbonImmutable $from): array
    {
        $rows = DB::select(
            'SELECT oi.product_id, oi.product_name,
                    sum(oi.quantity) AS units,
                    sum(oi.line_total) AS revenue
               FROM order_items oi
               JOIN orders o ON o.id = oi.order_id
              WHERE oi.tenant_id = ?
                AND o.created_at >= ?
                AND o.status IN ' . self::SOLD . '
              GROUP BY oi.product_id, oi.product_name
              ORDER BY units DESC, revenue DESC
              LIMIT 5',
            [$tenantId, $from]
        );

        return array_map(fn ($r) => [
            'product_id' => $r->product_id !== null ? (int) $r->product_id : null,
            'name' => $r->product_name,
            'units' => (int) $r->units,
            'revenue' => number_format((float) $r->revenue, 2, '.', ''),
        ], $rows);
    }

    private function paymentsByMethod(int $tenantId, CarbonImmutable $from): array
    {
        $rows = DB::select(
            'SELECT method, count(*) AS payments, sum(amount) AS amount
               FROM payments
              WHERE tenant_id = ? AND status = \'aprobado\' AND created_at >= ?
              GROUP BY method
              ORDER BY amount DESC',
            [$tenantId, $from]
        );

        return array_map(fn ($r) => [
            'method' => $r->method,
            'payments' => (int) $r->payments,
            'amount' => number_format((float) $r->amount, 2, '.', ''),
        ], $rows);
    }
}
