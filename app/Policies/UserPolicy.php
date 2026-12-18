<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permisos;

/** Gestión de usuarios en el panel: permiso «usuarios.gestionar». */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::USUARIOS);
    }

    public function view(User $user): bool
    {
        return $user->can(Permisos::USUARIOS);
    }

    public function create(User $user): bool
    {
        return $user->can(Permisos::USUARIOS);
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::USUARIOS);
    }

    /** Las cuentas se desactivan, no se borran: conservan su historial. */
    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
