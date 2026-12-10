<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Services\DashboardService;

/**
 * Las métricas del dashboard se cachean por tenant; cualquier cambio de
 * estado las invalida para que el admin vea datos frescos.
 */
class FlushTenantDashboard
{
    public function handle(OrderStatusChanged $event): void
    {
        DashboardService::flush($event->tenantId);
    }
}
