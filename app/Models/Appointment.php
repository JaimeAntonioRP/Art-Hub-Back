<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cita para digitalizar obras: la pide el artista o el equipo, y el equipo la confirma. */
class Appointment extends Model
{
    public const STATUS_SOLICITADA = 'solicitada';
    public const STATUS_CONFIRMADA = 'confirmada';
    public const STATUS_REALIZADA = 'realizada';
    public const STATUS_CANCELADA = 'cancelada';

    public const STATUS_LABELS = [
        self::STATUS_SOLICITADA => 'Por confirmar',
        self::STATUS_CONFIRMADA => 'Confirmada',
        self::STATUS_REALIZADA  => 'Realizada',
        self::STATUS_CANCELADA  => 'Cancelada',
    ];

    public const OPEN = [self::STATUS_SOLICITADA, self::STATUS_CONFIRMADA];

    /** Las horas se eligen y se muestran en hora de Perú; en la base van en UTC. */
    public const TIMEZONE = 'America/Lima';

    protected $fillable = ['artist_id', 'starts_at', 'place', 'note', 'status'];

    protected $attributes = ['status' => self::STATUS_SOLICITADA];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function when(): string
    {
        return $this->starts_at->copy()->timezone(self::TIMEZONE)->format('d/m/Y H:i');
    }
}
