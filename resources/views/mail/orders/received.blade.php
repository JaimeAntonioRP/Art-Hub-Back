<x-mail::message>
# Recibimos tu pedido

Hola, {{ $order->buyer_name }}. Gracias por elegir una obra de ArtHub. Tu pedido es el **{{ $order->code }}**.

@include('mail.orders.summary')

## Cómo sigue

@foreach (preg_split('/\R/', trim($paymentInstructions)) as $line)
{{ $line }}

@endforeach
{{ $shippingNote }}

<x-mail::button :url="$order->publicUrl()">
Ver mi pedido
</x-mail::button>

Si tienes dudas, responde a este correo e indica tu número de pedido.

El equipo de ArtHub
</x-mail::message>
