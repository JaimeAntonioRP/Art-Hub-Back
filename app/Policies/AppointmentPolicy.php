<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;
use App\Support\Permisos;

/** Citas: con «citas.gestionar», todas; con «citas.propias», solo las del propio perfil de artista. */
class AppointmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::CITAS) || ($user->can(Permisos::CITAS_PROPIAS) && $user->artist !== null);
    }

    public function view(User $user, Appointment $appointment): bool
    {
        return $user->can(Permisos::CITAS) || $this->owns($user, $appointment);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Solo mientras la cita sigue en pie. */
    public function update(User $user, Appointment $appointment): bool
    {
        return $appointment->isOpen() && $this->view($user, $appointment);
    }

    public function delete(User $user): bool
    {
        return false; // se cancelan, no se borran
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function owns(User $user, Appointment $appointment): bool
    {
        return $user->can(Permisos::CITAS_PROPIAS)
            && $user->artist !== null
            && (int) $appointment->artist_id === (int) $user->artist->id;
    }
}
