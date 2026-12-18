<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permisos;

/** Ventas y propietarios en el panel: permiso «ventas.gestionar». */
class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }

    public function view(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }

    public function create(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }

    public function delete(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permisos::VENTAS);
    }
}
