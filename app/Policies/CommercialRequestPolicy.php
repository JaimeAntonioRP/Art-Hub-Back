<?php

namespace App\Policies;

use App\Models\CommercialRequest;
use App\Models\User;
use App\Support\Permisos;

/**
 * Solicitudes comerciales: quien tiene «solicitudes.todas» las atiende; quien tiene
 * «solicitudes.propias» solo ve las suyas (las envió con su cuenta o con su correo verificado).
 */
class CommercialRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::SOLICITUDES_TODAS) || $user->can(Permisos::SOLICITUDES_PROPIAS);
    }

    public function view(User $user, CommercialRequest $request): bool
    {
        return $user->can(Permisos::SOLICITUDES_TODAS)
            || ($user->can(Permisos::SOLICITUDES_PROPIAS) && $this->owns($user, $request));
    }

    public function create(User $user): bool
    {
        return false; // se envían desde la ficha de cada obra en el sitio
    }

    public function update(User $user): bool
    {
        return $user->can(Permisos::SOLICITUDES_TODAS);
    }

    public function delete(User $user): bool
    {
        return $user->can(Permisos::SOLICITUDES_TODAS);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can(Permisos::SOLICITUDES_TODAS);
    }

    private function owns(User $user, CommercialRequest $request): bool
    {
        return (int) $request->user_id === (int) $user->id
            || ($user->hasVerifiedEmail() && strcasecmp((string) $request->email, $user->email) === 0);
    }
}
