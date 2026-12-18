<?php

namespace App\Policies;

use App\Models\ArtistCategory;
use App\Models\User;
use App\Support\Permisos;

/** Categorías de artista: las gestiona quien gestiona artistas. */
class ArtistCategoryPolicy
{
    public function viewAny(User $user): bool { return $user->can(Permisos::ARTISTAS); }
    public function create(User $user): bool { return $user->can(Permisos::ARTISTAS); }
    public function update(User $user): bool { return $user->can(Permisos::ARTISTAS); }
    public function delete(User $user, ArtistCategory $category): bool { return $user->can(Permisos::ARTISTAS); }
    public function deleteAny(User $user): bool { return false; }
}
