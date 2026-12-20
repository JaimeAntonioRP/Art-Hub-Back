<?php

namespace App\Support;

use App\Models\Artwork;
use App\Models\PurchaseOption;
use Illuminate\Validation\ValidationException;

/**
 * Compra de una obra con opciones (sin pago en línea). Decide si una obra se puede comprar,
 * qué opciones se le ofrecen y cuánto cuesta lo elegido. El precio siempre se calcula aquí,
 * en el servidor: nunca se confía en lo que manda el navegador.
 */
final class Checkout
{
    /** Se compra directo solo una obra publicada, disponible y con precio a la vista. */
    public static function purchasable(Artwork $artwork): bool
    {
        return $artwork->status === Artwork::STATUS_PUBLICADO
            && ! $artwork->is_sample
            && $artwork->availability === 'disponible'
            && $artwork->show_price
            && $artwork->price !== null
            && (bool) PurchaseSettings::get('compras_activas');
    }

    /** @return \Illuminate\Support\Collection<int, PurchaseOption> */
    private static function optionsFor(Artwork $artwork)
    {
        return PurchaseOption::active()->get()->filter(fn (PurchaseOption $o) => $o->fitsSupport($artwork->support))->values();
    }

    /** Lo que necesita la ficha para el selector de compra, o null si la obra no se compra directo. */
    public static function offer(Artwork $artwork): ?array
    {
        if (! self::purchasable($artwork)) {
            return null;
        }

        $currency = $artwork->currency;
        $options = self::optionsFor($artwork);
        if ($options->isEmpty()) {
            return null;
        }

        return [
            'currency' => $currency,
            'base_price' => (float) $artwork->price,
            'options' => $options->map(fn (PurchaseOption $o) => [
                ...$o->toFrame(),
                'price' => $o->priceIn($currency),
                'ships_international' => $o->ships_international,
                'is_default' => $o->is_default,
                'extras' => collect($o->extras ?? [])->map(fn (array $g) => [
                    'name' => $g['name'],
                    'choices' => collect($g['choices'] ?? [])->map(fn (array $c) => [
                        'name' => $c['name'],
                        'price' => (float) ($currency === 'PEN' ? ($c['price_pen'] ?? 0) : ($c['price_usd'] ?? 0)),
                    ])->values()->all(),
                ])->filter(fn (array $g) => $g['choices'] !== [])->values()->all(),
            ])->values()->all(),
            'countries' => PurchaseSettings::countries(),
            'home_country' => Paises::PERU,
            'notes' => [
                'peru' => PurchaseSettings::get('compras_aviso_peru'),
                'international' => PurchaseSettings::get('compras_aviso_internacional'),
                'shipping' => PurchaseSettings::get('compras_envio'),
            ],
        ];
    }

    /**
     * Acabados para probar sobre la foto cuando la obra no se compra directo (de muestra,
     * reservada, sin precio…). Sin precios. Null si la obra se compra: ahí se usa la oferta.
     */
    public static function framePreview(Artwork $artwork): ?array
    {
        if (self::offer($artwork) !== null) {
            return null;
        }

        return PurchaseOption::where('show_in_preview', true)->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (PurchaseOption $o) => $o->fitsSupport($artwork->support))
            ->map->toFrame()->values()->all();
    }

    /**
     * Precio de lo elegido. $extras: por cada grupo de extras de la opción, el índice de la
     * opción elegida (si falta, la primera).
     *
     * @param  array<int, int|string|null>  $extras
     * @return array{presentation: array, extras: list<array>, options_price: float, total: float}
     *
     * @throws ValidationException
     */
    public static function quote(Artwork $artwork, int $optionId, array $extras, string $country): array
    {
        $option = self::optionsFor($artwork)->firstWhere('id', $optionId);
        if (! $option) {
            throw ValidationException::withMessages(['option_id' => 'Elige cómo quieres recibir la obra.']);
        }

        $countries = array_column(PurchaseSettings::countries(), 'code');
        if (! in_array($country, $countries, true)) {
            throw ValidationException::withMessages(['country' => 'Por ahora no enviamos a ese país. Escríbenos y lo coordinamos.']);
        }
        if ($country !== Paises::PERU && ! $option->ships_international) {
            throw ValidationException::withMessages(['option_id' => "«{$option->name}» solo se envía dentro del Perú."]);
        }

        $currency = $artwork->currency;
        $chosen = [];
        foreach (array_values($option->extras ?? []) as $i => $group) {
            $choices = array_values($group['choices'] ?? []);
            if ($choices === []) {
                continue;
            }
            $index = (int) ($extras[$i] ?? 0);
            if (! isset($choices[$index])) {
                throw ValidationException::withMessages(['extras' => "Elige una opción de «{$group['name']}»."]);
            }
            $choice = $choices[$index];
            $chosen[] = [
                'group' => $group['name'],
                'choice' => $choice['name'],
                'price' => (float) ($currency === 'PEN' ? ($choice['price_pen'] ?? 0) : ($choice['price_usd'] ?? 0)),
            ];
        }

        $optionsPrice = $option->priceIn($currency) + array_sum(array_column($chosen, 'price'));

        return [
            'presentation' => ['id' => $option->id, 'name' => $option->name, 'price' => $option->priceIn($currency)],
            'extras' => $chosen,
            'options_price' => round($optionsPrice, 2),
            'total' => round((float) $artwork->price + $optionsPrice, 2),
        ];
    }
}
