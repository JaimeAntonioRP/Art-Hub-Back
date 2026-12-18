<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permisos;

/** Páginas del sitio en el panel: permiso «contenido.gestionar». */
class PagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }

    public function view(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }

    public function create(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }

    public function delete(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permisos::CONTENIDO);
    }
}
