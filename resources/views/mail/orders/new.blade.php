<x-mail::message>
# Nuevo pedido {{ $order->code }}

**{{ $order->buyer_name }}** quiere comprar «{{ $order->artwork->title }}».

@include('mail.orders.summary')

**Correo:** {{ $order->buyer_email }}
@if ($order->buyer_phone)
**Teléfono o WhatsApp:** {{ $order->buyer_phone }}
@endif
@if ($order->message)

> {{ $order->message }}
@endif

Escríbele para coordinar el pago y confirma el pago en el panel cuando llegue.

<x-mail::button :url="$panelUrl">
Abrir el pedido en el panel
</x-mail::button>
</x-mail::message>
