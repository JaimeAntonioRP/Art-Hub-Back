<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Categoría de artista (emergente, consagrado…), editable en el panel. */
class ArtistCategory extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'sort'];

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

    /** @return array{name: string, slug: string} */
    public function toPublic(): array
    {
        return $this->only(['name', 'slug']);
    }
}
