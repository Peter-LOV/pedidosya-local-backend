<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Factura {{ $order->code }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #222; margin: 32px; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #666; }
        .header { display: table; width: 100%; margin-bottom: 24px; }
        .header > div { display: table-cell; vertical-align: top; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; }
        th { background: #f4f4f4; }
        td.num, th.num { text-align: right; }
        .totals td { border: none; }
        .totals .grand td { font-weight: bold; font-size: 14px; border-top: 2px solid #222; }
        .footer { margin-top: 32px; font-size: 10px; color: #888; }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <h1>{{ $tenant->name }}</h1>
            @if ($tenant->phone)<div class="muted">Tel. {{ $tenant->phone }}</div>@endif
        </div>
        <div class="right">
            <strong>FACTURA</strong><br>
            Pedido {{ $order->code }}<br>
            <span class="muted">Pagado: {{ $order->paid_at?->format('d/m/Y H:i') }}</span>
        </div>
    </div>

    <p>
        <strong>Cliente:</strong> {{ $order->customer?->name }} ({{ $order->customer?->email }})<br>
        <strong>Entrega:</strong> {{ $order->delivery_address }}
        @if ($order->delivery_phone) · {{ $order->delivery_phone }} @endif
    </p>

    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="num">Cant.</th>
                <th class="num">P. unitario</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->product_name }}@if ($item->notes)<br><span class="muted">{{ $item->notes }}</span>@endif</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">${{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="num">${{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td class="num">Subtotal</td><td class="num" style="width: 120px">${{ number_format((float) $order->subtotal, 2) }}</td></tr>
        <tr><td class="num">Envío</td><td class="num">${{ number_format((float) $order->delivery_fee, 2) }}</td></tr>
        <tr class="grand"><td class="num">TOTAL</td><td class="num">${{ number_format((float) $order->total, 2) }}</td></tr>
    </table>

    @if ($order->activePayment)
        <p>
            <strong>Pago:</strong> {{ $order->activePayment->method->label() }}
            · Ref. {{ $order->activePayment->provider_reference }}
            @if (!empty($order->activePayment->meta['last4'])) · **** {{ $order->activePayment->meta['last4'] }} @endif
        </p>
    @endif

    <div class="footer">
        Documento generado automáticamente por PedidosYa Local (caso práctico académico, sin validez tributaria).
    </div>
</body>
</html>
