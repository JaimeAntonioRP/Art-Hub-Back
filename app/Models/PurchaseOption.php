<?php

namespace App\Models;

use App\Support\Disks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Cómo se entrega una obra comprada (enrollada en tubo, con bastidor, enmarcada…), con su
 * precio adicional en soles y en dólares (se usa el de la moneda de la obra), si se envía
 * fuera del Perú, para qué soportes vale y sus extras (madera, acabado…). Editable en el panel.
 */
class PurchaseOption extends Model
{
    /** Estilos que el sitio sabe dibujar en la vista previa (components/catalog/frames.css). */
    public const FRAME_STYLES = [
        'tubo' => 'Sin marco (enrollada en tubo)',
        'bastidor' => 'Bastidor profundo',
        'flotante' => 'Flotante',
        'filete' => 'Filete blanco con café',
        'nogal' => 'Nogal',
        'dorado' => 'Dorado cusqueño',
        'textil' => 'Textil andino',
    ];

    protected $fillable = [
        'name', 'description', 'frame_style', 'image', 'show_in_preview', 'price_pen', 'price_usd', 'ships_international',
        'supports', 'extras', 'is_default', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'price_pen' => 'decimal:2',
            'price_usd' => 'decimal:2',
            'ships_international' => 'boolean',
            'supports' => 'array',
            'extras' => 'array',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'show_in_preview' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    /** Un marco o bastidor sin precio saldría como «Incluido»: no se puede poner a la venta. */
    public static function lacksPrice(?string $frameStyle, mixed $pricePen, mixed $priceUsd): bool
    {
        return filled($frameStyle) && $frameStyle !== 'tubo' && ((float) $pricePen <= 0 || (float) $priceUsd <= 0);
    }

    /** Lo que el sitio necesita para dibujar la opción en «Elegir marco». */
    public function toFrame(): array
    {
        return [
            ...$this->only(['id', 'name', 'description', 'frame_style']),
            'image_url' => Disks::mediaUrl($this->image),
        ];
    }

    /** Adicional en la moneda de la obra. */
    public function priceIn(string $currency): float
    {
        return (float) ($currency === 'PEN' ? $this->price_pen : $this->price_usd);
    }

    /** ¿Vale para el soporte de esta obra? (por ejemplo, el passepartout solo para papel). */
    public function fitsSupport(?string $support): bool
    {
        $supports = array_filter($this->supports ?? []);
        if ($supports === []) {
            return true;
        }

        return $support !== null && collect($supports)->contains(fn (string $s) => Str::contains(Str::lower($support), Str::lower($s)));
    }
}
