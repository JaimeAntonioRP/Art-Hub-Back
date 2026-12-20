<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Artwork;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NewOrder;
use App\Notifications\OrderReceived;
use App\Notifications\PanelNotice;
use App\Support\Checkout;
use App\Support\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Pedido de compra desde la ficha de una obra, con la presentación y los extras elegidos.
 * No hay pago en línea: el comprador recibe la confirmación y el equipo coordina el pago.
 */
class OrderController extends Controller
{
    public function store(Request $request, int $artworkId): JsonResponse
    {
        $artwork = Artwork::published()->findOrFail($artworkId);
        abort_unless(Checkout::purchasable($artwork), 422, 'Esta obra no se puede comprar en línea. Escríbenos desde su ficha y te ayudamos.');

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:40',
            'country' => 'required|string|size:2',
            'city' => 'nullable|string|max:120',
            'option_id' => 'required|integer',
            'extras' => 'nullable|array|max:10',
            'extras.*' => 'nullable|integer|min:0',
            'message' => 'nullable|string|max:2000',
            'consent' => 'accepted',
            'website' => 'prohibited', // campo trampa para bots
        ], [
            'name.required' => 'Escribe tu nombre.',
            'email.required' => 'Escribe tu correo: ahí te llega la confirmación.',
            'email.email' => 'Revisa el correo: parece incompleto.',
            'country.*' => 'Elige el país de envío.',
            'option_id.*' => 'Elige cómo quieres recibir la obra.',
            '*.max' => 'Es demasiado largo (máximo :max caracteres).',
            'consent.accepted' => 'Debes aceptar que usemos tus datos para gestionar tu pedido.',
            'website.prohibited' => 'No pudimos procesar el pedido.',
        ]);

        $country = strtoupper($data['country']);
        $quote = Checkout::quote($artwork, (int) $data['option_id'], $data['extras'] ?? [], $country);

        $order = Order::create([
            'artwork_id' => $artwork->id,
            'user_id' => auth('sanctum')->id(),
            'buyer_name' => $data['name'],
            'buyer_email' => $data['email'],
            'buyer_phone' => $data['phone'] ?? null,
            'country' => $country,
            'city' => $data['city'] ?? null,
            'message' => $data['message'] ?? null,
            'presentation' => $quote['presentation'],
            'extras' => $quote['extras'],
            'currency' => $artwork->currency,
            'base_price' => $artwork->price,
            'options_price' => $quote['options_price'],
            'total' => $quote['total'],
        ])->refresh();

        // El pedido ya quedó guardado: si el correo falla, se registra y el comprador igual ve su pedido.
        try {
            Notification::route('mail', [$order->buyer_email => $order->buyer_name])->notify(new OrderReceived($order));
            Notification::send(User::withPermission(Permisos::PEDIDOS)->get(), new NewOrder($order));
            PanelNotice::toArtist($artwork->artist?->user, "¿Sigue disponible «{$artwork->title}»?",
                "Tenemos un comprador para «{$artwork->title}». Confirma en tu panel si la obra sigue disponible.", '/panel/confirmar-disponibilidad');
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(self::present($order), 201);
    }

    /** Página privada del pedido: se abre con el enlace del correo de confirmación. */
    public function show(string $token): JsonResponse
    {
        $order = Order::with('artwork')->where('token', $token)->firstOrFail();

        return response()->json(self::present($order));
    }

    private static function present(Order $order): array
    {
        return [
            'code' => $order->code,
            'token' => $order->token,
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
            'created_at' => $order->created_at->toIso8601String(),
            'buyer_name' => $order->buyer_name,
            'buyer_email' => $order->buyer_email,
            'country' => $order->country,
            'country_name' => $order->countryName(),
            'city' => $order->city,
            'currency' => $order->currency,
            'base_price' => (float) $order->base_price,
            'presentation' => $order->presentation,
            'extras' => $order->extras ?? [],
            'total' => (float) $order->total,
            'artwork' => $order->artwork->toCard(),
            'payment_instructions' => (string) \App\Support\PurchaseSettings::get('compras_instrucciones_pago'),
            'shipping_note' => (string) \App\Support\PurchaseSettings::get('compras_envio'),
        ];
    }
}
