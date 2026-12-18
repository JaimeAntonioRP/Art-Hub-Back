{{-- Resumen del pedido, igual en todos los correos. --}}
<x-mail::table>
| | |
|:--|--:|
| **{{ $order->artwork->title }}**<br>{{ $order->artwork->artist_name }} · {{ $order->artwork->code }} | {{ $order->money($order->base_price) }} |
| {{ $order->presentation['name'] }} | {{ (float) $order->presentation['price'] > 0 ? '+ '.$order->money($order->presentation['price']) : 'Incluido' }} |
@foreach ($order->extras ?? [] as $extra)
| {{ $extra['group'] }}: {{ $extra['choice'] }} | {{ (float) $extra['price'] > 0 ? '+ '.$order->money($extra['price']) : 'Incluido' }} |
@endforeach
| **Total** (sin envío) | **{{ $order->money($order->total) }}** |
</x-mail::table>

**Envío a:** {{ $order->city ? $order->city.', ' : '' }}{{ $order->countryName() }}
