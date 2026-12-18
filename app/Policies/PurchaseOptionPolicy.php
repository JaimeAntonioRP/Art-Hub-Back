<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Permisos;

/** Opciones de compra (presentaciones, marcos, extras): permiso «compras.configurar». */
class PurchaseOptionPolicy
{
    public function viewAny(User $user): bool { return $user->can(Permisos::COMPRAS_CONFIG); }
    public function create(User $user): bool { return $user->can(Permisos::COMPRAS_CONFIG); }
    public function update(User $user): bool { return $user->can(Permisos::COMPRAS_CONFIG); }
    // Se desactivan en lugar de borrarse: los pedidos guardan una copia, pero así queda el historial.
    public function delete(User $user): bool { return $user->can(Permisos::COMPRAS_CONFIG); }
    public function deleteAny(User $user): bool { return false; }
}
