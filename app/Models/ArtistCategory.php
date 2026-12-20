<?php

namespace App\Models;

use App\Support\Disks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

/**
 * Colección de autor (Grandes maestros, En ascenso…): agrupa a los artistas por trayectoria.
 * Se edita en el panel; cada artista pertenece a una.
 */
class ArtistCategory extends Model
{
    public const STATUS_DISPONIBLE = 'disponible';
    public const STATUS_PROXIMAMENTE = 'proximamente';

    public const STATUS_LABELS = [
        self::STATUS_DISPONIBLE => 'Disponible ahora',
        self::STATUS_PROXIMAMENTE => 'Próximamente',
    ];

    /** Estilo de la sala en el sitio. */
    public const THEMES = [
        'claro' => 'Claro',
        'noche' => 'Azul noche con detalles dorados',
    ];

    protected $fillable = ['name', 'slug', 'description', 'price_label', 'status', 'theme', 'image', 'sort'];

    protected $attributes = [
        'status' => self::STATUS_PROXIMAMENTE,
        'theme' => 'claro',
    ];

    protected static function booted(): void
    {
        static::saving(function (ArtistCategory $category) {
            $category->slug = Str::slug($category->slug ?: $category->name);
        });
    }

    public function artists(): HasMany
    {
        return $this->hasMany(Artist::class);
    }

    public function artworks(): HasManyThrough
    {
        return $this->hasManyThrough(Artwork::class, Artist::class);
    }

    /** @return array{name: string, slug: string} */
    public function toPublic(): array
    {
        return $this->only(['name', 'slug']);
    }

    /** Todas las colecciones, en el orden del panel, para la portada y /colecciones. */
    public static function forSite(): array
    {
        return static::query()
            ->withCount(['artworks as total_obras' => fn ($q) => $q->where('artworks.status', Artwork::STATUS_PUBLICADO)])
            ->orderBy('sort')->orderBy('name')
            ->get()
            ->map(fn (self $c) => [
                ...$c->only(['name', 'slug', 'description', 'price_label', 'status', 'theme', 'total_obras']),
                'image_url' => Disks::mediaUrl($c->image),
            ])
            ->all();
    }
}
