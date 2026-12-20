<?php

namespace App\Models;

use App\Notifications\OrderStatusChanged;
use App\Notifications\PanelNotice;
use App\Support\Paises;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pedido de compra de una obra con la presentación y los extras elegidos. No hay pago en
 * línea: el pedido queda «pendiente de pago» y el equipo confirma el pago en el panel.
 * Lo elegido se guarda como copia, así un cambio posterior de precios no altera el pedido.
 */
class Order extends Model
{
    public const STATUS_PENDIENTE = 'pendiente_pago';
    public const STATUS_PAGADO = 'pago_confirmado';
    public const STATUS_ENVIADO = 'enviado';
    public const STATUS_ENTREGADO = 'entregado';
    public const STATUS_CANCELADO = 'cancelado';

    public const STATUS_LABELS = [
        self::STATUS_PENDIENTE => 'Pendiente de pago',
        self::STATUS_PAGADO    => 'Pago confirmado',
        self::STATUS_ENVIADO   => 'Enviado',
        self::STATUS_ENTREGADO => 'Entregado',
        self::STATUS_CANCELADO => 'Cancelado',
    ];

    /** Estados abiertos: cuentan como pedido en curso de la obra. */
    public const OPEN = [self::STATUS_PENDIENTE, self::STATUS_PAGADO, self::STATUS_ENVIADO];

    private const TRANSITIONS = [
        self::STATUS_PENDIENTE => [self::STATUS_PAGADO, self::STATUS_CANCELADO],
        self::STATUS_PAGADO    => [self::STATUS_ENVIADO, self::STATUS_ENTREGADO, self::STATUS_CANCELADO],
        self::STATUS_ENVIADO   => [self::STATUS_ENTREGADO],
    ];

    /** Respuesta del artista a «¿sigue disponible?» (vacío: todavía no responde). */
    public const ANSWER_YES = 'disponible';
    public const ANSWER_NO = 'no_disponible';

    public const ANSWER_LABELS = [
        self::ANSWER_YES => 'Sí, sigue disponible',
        self::ANSWER_NO  => 'Ya no está disponible',
    ];

    protected $fillable = [
        'artwork_id', 'user_id', 'buyer_name', 'buyer_email', 'buyer_phone', 'country', 'city', 'message',
        'presentation', 'extras', 'currency', 'base_price', 'options_price', 'total', 'status', 'admin_notes',
    ];

    protected function casts(): array
    {
        return [
            'presentation' => 'array',
            'extras' => 'array',
            'base_price' => 'decimal:2',
            'options_price' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'artist_answered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->token ??= Str::random(40);
        });
        // Código legible para el comprador y el equipo: AH-PED-2026-000001.
        static::created(function (Order $order) {
            $order->forceFill(['code' => sprintf('AH-PED-%s-%06d', $order->created_at->format('Y'), $order->id)])->saveQuietly();
        });
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Pedidos de un usuario: hechos con su cuenta o, si verificó su correo, con ese correo. */
    public function scopeOwnedBy(Builder $query, ?User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('user_id', $user?->id ?? 0)
            ->when($user?->hasVerifiedEmail(), fn (Builder $q) => $q->orWhere('buyer_email', $user->email)));
    }

    public function countryName(): string
    {
        return Paises::name($this->country);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function money(float|string|null $amount): string
    {
        $symbol = $this->currency === 'PEN' ? 'S/' : 'USD';

        return $symbol.' '.number_format((float) $amount, 2, '.', ',');
    }

    /** «Enmarcada (Pino, Nogal oscuro, Acrílico)». */
    public function presentationSummary(): string
    {
        $extras = collect($this->extras ?? [])->pluck('choice')->implode(', ');

        return $this->presentation['name'].($extras !== '' ? " ({$extras})" : '');
    }

    /** URL privada del pedido en el sitio. */
    public function publicUrl(): string
    {
        return config('app.frontend_url')."/pedidos/{$this->token}";
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /** Pedidos en los que el artista todavía puede decir si la obra sigue disponible. */
    public function scopeForArtist(Builder $query, ?Artist $artist): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDIENTE, self::STATUS_PAGADO])
            ->whereHas('artwork', fn (Builder $q) => $q->where('artist_id', $artist?->id ?? 0));
    }

    /**
     * Respuesta del artista. Si la obra ya no está, deja de ofrecerse en el catálogo; el pedido
     * no se cancela solo: el equipo habla antes con el comprador.
     */
    public function answerAvailability(string $answer): void
    {
        DB::transaction(function () use ($answer) {
            $this->forceFill(['artist_answer' => $answer, 'artist_answered_at' => now()])->save();
            if ($answer === self::ANSWER_NO && $this->artwork->availability === 'disponible') {
                $this->artwork->update(['availability' => 'no_venta']);
            }
        });

        $label = self::ANSWER_LABELS[$answer];
        PanelNotice::toTeam(Permisos::PEDIDOS, "{$this->code}: {$label}",
            "{$this->artwork->artist_name} respondió sobre «{$this->artwork->title}»: {$label}.", "/panel/pedidos/{$this->id}");
    }

    /**
     * Cambia el estado y avisa al comprador. Con el pago confirmado la obra queda reservada
     * (nadie más puede comprarla); si se cancela un pedido pagado, vuelve a estar disponible.
     */
    public function transitionTo(string $status, ?string $note = null): void
    {
        if (! $this->canTransitionTo($status)) {
            throw new InvalidArgumentException("No se puede pasar de «{$this->statusLabel()}» a «".(self::STATUS_LABELS[$status] ?? $status).'».');
        }

        $wasPaid = in_array($this->status, [self::STATUS_PAGADO, self::STATUS_ENVIADO], true);

        DB::transaction(function () use ($status, $wasPaid) {
            $this->status = $status;
            if ($status === self::STATUS_PAGADO) {
                $this->paid_at = now();
                if ($this->artwork->availability === 'disponible') {
                    $this->artwork->update(['availability' => 'reservada']);
                }
            }
            if ($status === self::STATUS_ENVIADO) {
                $this->shipped_at = now();
            }
            if ($status === self::STATUS_CANCELADO && $wasPaid && $this->artwork->availability === 'reservada') {
                $this->artwork->update(['availability' => 'disponible']);
            }
            $this->save();
        });

        \Illuminate\Support\Facades\Notification::route('mail', [$this->buyer_email => $this->buyer_name])
            ->notify(new OrderStatusChanged($this, $note));
    }
}
