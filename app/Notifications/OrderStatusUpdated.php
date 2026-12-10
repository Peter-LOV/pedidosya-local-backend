<?php

namespace App\Notifications;

use App\Enums\OrderStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al cliente de que su pedido cambió de estado.
 * Canales: correo (MAIL_MAILER=log en local → storage/logs) y base de datos
 * (GET /api/v1/notifications).
 */
class OrderStatusUpdated extends Notification
{
    use Queueable;

    public function __construct(
        public int $orderId,
        public string $code,
        public ?string $from,
        public string $to,
        public string $total,
        public ?string $cancelReason = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = OrderStatus::from($this->to);

        $mail = (new MailMessage)
            ->subject("Tu pedido {$this->code}: {$status->label()}")
            ->greeting("Hola {$notifiable->name},")
            ->line($this->message());

        if ($status === OrderStatus::Cancelado && $this->cancelReason) {
            $mail->line("Motivo: {$this->cancelReason}");
        }

        return $mail->line("Total del pedido: \${$this->total}");
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->orderId,
            'code' => $this->code,
            'from' => $this->from,
            'to' => $this->to,
            'status_label' => OrderStatus::from($this->to)->label(),
            'message' => $this->message(),
        ];
    }

    private function message(): string
    {
        return match (OrderStatus::from($this->to)) {
            OrderStatus::Pagado => 'Recibimos tu pago. El restaurante confirmará tu pedido en breve.',
            OrderStatus::Confirmado => 'El restaurante aceptó tu pedido.',
            OrderStatus::EnPreparacion => 'Tu pedido se está preparando.',
            OrderStatus::Listo => 'Tu pedido está listo y espera al repartidor.',
            OrderStatus::EnCamino => '¡Tu pedido va en camino!',
            OrderStatus::Entregado => 'Tu pedido fue entregado. ¡Buen provecho!',
            OrderStatus::Cancelado => 'Tu pedido fue cancelado. Si ya pagaste, el reembolso está en proceso.',
            OrderStatus::Pendiente => 'Recibimos tu pedido.',
        };
    }
}
