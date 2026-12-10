<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * "Generación de facturas en PDF" en segundo plano.
 *
 * Renderizar un PDF tarda cientos de milisegundos: si se hiciera dentro de la
 * petición de pago, el cliente esperaría ese tiempo. Aquí lo hace el worker.
 *
 * Usa barryvdh/laravel-dompdf si está instalado
 * (composer require barryvdh/laravel-dompdf). Si no, guarda la factura en
 * HTML: el endpoint de descarga sirve el formato que exista.
 */
class GenerateOrderInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 30, 120];

    public function __construct(
        public int $orderId,
        public int $tenantId,
    ) {
        $this->onQueue('invoices');
    }

    public function handle(): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        Tenancy::run($tenant, function (Tenant $tenant) {
            $order = Order::query()
                ->with(['customer:id,name,email', 'items', 'activePayment'])
                ->find($this->orderId);

            if (! $order) {
                return;
            }

            $html = view('invoices.order', ['order' => $order, 'tenant' => $tenant])->render();

            $base = "invoices/{$tenant->id}/{$order->code}";

            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $path = "{$base}.pdf";
                Storage::disk('local')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output());
            } else {
                $path = "{$base}.html";
                Storage::disk('local')->put($path, $html);
            }

            $order->forceFill(['invoice_path' => $path])->save();

            Log::info('order.invoice_generated', [
                'tenant_id' => $tenant->id,
                'order_id' => $order->id,
                'path' => $path,
            ]);
        });
    }
}
