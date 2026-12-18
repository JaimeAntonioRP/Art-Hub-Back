<x-mail::message>
# {{ $title }}

Hola, {{ $order->buyer_name }}. {{ $intro }}

@if ($note)
> {{ $note }}

@endif
@include('mail.orders.summary')

<x-mail::button :url="$order->publicUrl()">
Ver mi pedido
</x-mail::button>

El equipo de ArtHub
</x-mail::message>
