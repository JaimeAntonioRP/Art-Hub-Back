<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Support\Permisos;

/** Roles y permisos en el panel: permiso «roles.gestionar». Los del sistema no se borran. */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::ROLES);
    }

    public function view(User $user): bool
    {
        return $user->can(Permisos::ROLES);
    }

    public function create(User $user): bool
    {
        return $user->can(Permisos::ROLES);
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::ROLES);
    }

    /** Solo roles creados en el panel y sin usuarios asignados. */
    public function delete(User $user, Role $role): bool
    {
        return $user->can(Permisos::ROLES) && ! $role->isSystem() && $role->users()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
