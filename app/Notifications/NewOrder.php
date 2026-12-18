<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al equipo (quien tiene «pedidos.gestionar») de un pedido nuevo. */
class NewOrder extends Notification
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
            ->subject("Nuevo pedido {$this->order->code}: «{$this->order->artwork->title}»")
            ->replyTo($this->order->buyer_email, $this->order->buyer_name)
            ->markdown('mail.orders.new', [
                'order' => $this->order,
                'panelUrl' => url("/panel/pedidos/{$this->order->id}"),
            ]);
    }
}
