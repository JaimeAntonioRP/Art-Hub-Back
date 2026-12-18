<?php

namespace App\Notifications;

use App\Models\Order;
use App\Support\PurchaseSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirmación al comprador: el resumen de su pedido y cómo sigue el pago. */
class OrderReceived extends Notification
{
    use Queueable;

    public function __construct(public Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Recibimos tu pedido {$this->order->code}")
            ->markdown('mail.orders.received', [
                'order' => $this->order,
                'paymentInstructions' => (string) PurchaseSettings::get('compras_instrucciones_pago'),
                'shippingNote' => (string) PurchaseSettings::get('compras_envio'),
            ]);
    }
}
