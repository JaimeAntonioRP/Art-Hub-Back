<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al comprador cuando su pedido cambia de estado (pago confirmado, enviado…). */
class OrderStatusChanged extends Notification
{
    use Queueable;

    private const TEXTS = [
        Order::STATUS_PAGADO => ['Confirmamos tu pago', 'Recibimos el pago de tu pedido. La obra ya es tuya: ahora preparamos el envío y te avisaremos cuando salga.'],
        Order::STATUS_ENVIADO => ['Tu obra está en camino', 'Tu obra ya salió. Te escribiremos con los datos de seguimiento si el envío los tiene.'],
        Order::STATUS_ENTREGADO => ['Tu obra fue entregada', 'Tu pedido figura como entregado. Gracias por confiar en ArtHub; esperamos que la disfrutes.'],
        Order::STATUS_CANCELADO => ['Tu pedido fue cancelado', 'Cancelamos tu pedido. Si no lo pediste tú o tienes dudas, responde a este correo.'],
    ];

    public function __construct(public Order $order, public ?string $note = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$title, $intro] = self::TEXTS[$this->order->status] ?? ['Tu pedido cambió de estado', "Ahora está: {$this->order->statusLabel()}."];

        return (new MailMessage)
            ->subject("{$title} · {$this->order->code}")
            ->markdown('mail.orders.status', [
                'order' => $this->order,
                'title' => $title,
                'intro' => $intro,
                'note' => $this->note,
            ]);
    }
}
