<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permisos;

/** Gestión de artistas en el panel: permiso «artistas.gestionar». */
class ArtistPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }

    public function view(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }

    public function create(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }

    public function delete(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permisos::ARTISTAS);
    }
}
