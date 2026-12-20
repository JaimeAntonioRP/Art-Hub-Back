<?php

namespace App\Models;

use App\Notifications\PanelNotice;
use App\Support\Disks;
use App\Support\Fingerprint;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Imagen de la galería de una obra (§8). Hay una sola principal por obra. */
class ArtworkImage extends Model
{
    public const KINDS = ['principal', 'adicional', 'posterior', 'detalle', 'firma'];

    public const KIND_LABELS = [
        'principal' => 'Principal',
        'adicional' => 'Adicional',
        'posterior' => 'Parte posterior',
        'detalle'   => 'Detalle',
        'firma'     => 'Firma',
    ];

    /** Respuesta del artista a una imagen que cargó el equipo (vacío: todavía no responde). */
    public const APPROVED = 'aprobada';
    public const NEEDS_FIX = 'correccion';

    protected $fillable = [
        'artwork_id', 'kind', 'path', 'position', 'is_primary', 'artist_approval', 'artist_note', 'artist_answered_at',
    ];

    /** Conversación interna entre el artista y el equipo: no sale en la API pública. */
    protected $hidden = ['artist_approval', 'artist_note', 'artist_answered_at'];

    protected $appends = ['url'];

    protected $attributes = [
        'kind' => 'adicional',
        'is_primary' => false,
    ];

    protected function casts(): array
    {
        return [
            'position'   => 'integer',
            'is_primary' => 'boolean',
            'artist_answered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ArtworkImage $image) {
            $image->position ??= (int) static::where('artwork_id', $image->artwork_id)->max('position') + 1;

            // La imagen que sube el propio artista ya tiene su visto bueno.
            $mine = auth()->user()?->artist?->id;
            if ($mine !== null && (int) $image->artwork?->artist_id === (int) $mine) {
                $image->artist_approval = self::APPROVED;
                $image->artist_answered_at = now();
            }
        });

        // "saving" corre antes que "creating": aquí se decide la principal y su tipo.
        static::saving(function (ArtworkImage $image) {
            if (! $image->exists && ! static::where('artwork_id', $image->artwork_id)->exists()) {
                $image->is_primary = true; // la primera imagen de la obra es la principal
            }

            // Huella de la imagen subida (§21): la usa el certificado para identificar la obra.
            if ($image->isDirty('path')) {
                $image->sha256 = $image->isStoredFile() ? Fingerprint::ofFile(Disks::mediaName(), $image->path) : null;
            }

            if ($image->is_primary) {
                $image->kind = 'principal';
            } elseif ($image->kind === 'principal') {
                $image->kind = 'adicional';
            }
        });

        static::saved(function (ArtworkImage $image) {
            if ($image->is_primary && ($image->wasRecentlyCreated || $image->wasChanged('is_primary'))) {
                static::where('artwork_id', $image->artwork_id)
                    ->whereKeyNot($image->getKey())
                    ->where('is_primary', true)
                    ->get()
                    ->each(fn (ArtworkImage $other) => $other->update(['is_primary' => false]));
            }
        });

        static::deleted(function (ArtworkImage $image) {
            if ($image->isStoredFile()) {
                Disks::media()->delete($image->path);
            }
            if ($image->is_primary) {
                static::where('artwork_id', $image->artwork_id)->orderBy('position')->first()
                    ?->update(['is_primary' => true]);
            }
        });
    }

    public function artwork(): BelongsTo
    {
        return $this->belongsTo(Artwork::class);
    }

    /** Imágenes de las obras de este artista. */
    public function scopeOfArtist(Builder $query, ?Artist $artist): Builder
    {
        return $query->whereHas('artwork', fn (Builder $q) => $q->where('artist_id', $artist?->id ?? 0));
    }

    /** Sin respuesta del artista, en obras que siguen en curso. */
    public function scopeWaitingArtist(Builder $query): Builder
    {
        return $query->whereNull('artist_approval')->whereHas('artwork', fn (Builder $q) => $q
            ->whereNotIn('status', [Artwork::STATUS_RECHAZADO, Artwork::STATUS_DESPUBLICADO]));
    }

    public function approve(): void
    {
        $this->update(['artist_approval' => self::APPROVED, 'artist_note' => null, 'artist_answered_at' => now()]);
    }

    public function requestFix(string $note): void
    {
        $this->update(['artist_approval' => self::NEEDS_FIX, 'artist_note' => $note, 'artist_answered_at' => now()]);

        $artwork = $this->artwork;
        PanelNotice::toTeam(Permisos::OBRAS_REVISAR, "Corregir una imagen de «{$artwork->title}»",
            "{$artwork->artist_name} pide corregir una imagen de «{$artwork->title}»: {$note}", "/panel/obras/{$artwork->id}/edit");
    }

    public function makePrimary(): void
    {
        $this->update(['is_primary' => true]);
    }

    /** Las imágenes antiguas son URLs o rutas del sitio; solo las subidas viven en el disco. */
    public function isStoredFile(): bool
    {
        return ! preg_match('#^(https?://|/)#', $this->path);
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn () => Disks::mediaUrl($this->path));
    }
}
