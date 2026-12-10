<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateOrderInvoice;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    /**
     * GET /orders/{order}/invoice
     *
     *  200 → descarga la factura (PDF, o HTML si dompdf no está instalado)
     *  202 → el worker todavía la está generando: reintentar en unos segundos
     *  409 → el pedido aún no está pagado
     */
    public function show(Request $request, int $order): Response|JsonResponse
    {
        $model = Order::query()->visibleTo($request->user())->findOrFail($order);

        if (! $model->paid_at) {
            return response()->json(['message' => 'La factura se emite cuando el pedido está pagado.'], 409);
        }

        $disk = Storage::disk('local');

        if (! $model->invoice_path || ! $disk->exists($model->invoice_path)) {
            // Por si el job se perdió (worker caído): se vuelve a encolar. Es idempotente.
            GenerateOrderInvoice::dispatch($model->id, $model->tenant_id);

            return response()->json([
                'message' => 'La factura se está generando. Intenta nuevamente en unos segundos.',
            ], 202)->header('Retry-After', '5');
        }

        $extension = pathinfo($model->invoice_path, PATHINFO_EXTENSION);

        return $disk->download(
            $model->invoice_path,
            "factura-{$model->code}.{$extension}",
            ['Content-Type' => $extension === 'pdf' ? 'application/pdf' : 'text/html; charset=UTF-8']
        );
    }
}
