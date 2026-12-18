<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Support\Permisos;

/** Pedidos: el equipo con «pedidos.gestionar» los atiende; el comprador ve los suyos. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::PEDIDOS) || $user->can(Permisos::PEDIDOS_PROPIOS);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->can(Permisos::PEDIDOS)
            || ($user->can(Permisos::PEDIDOS_PROPIOS) && Order::whereKey($order->id)->ownedBy($user)->exists());
    }

    public function create(User $user): bool { return false; } // se hacen desde la ficha de la obra
    public function update(User $user): bool { return $user->can(Permisos::PEDIDOS); }
    public function delete(User $user): bool { return false; } // se cancelan, no se borran
    public function deleteAny(User $user): bool { return false; }
}
