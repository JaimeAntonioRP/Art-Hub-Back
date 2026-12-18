<?php

namespace App\Policies;

use App\Models\Artist;
use App\Models\Artwork;
use App\Models\User;
use App\Support\Permisos;

/**
 * Quién gestiona cada obra en el panel (§7): con «obras.todas», todas; con «obras.revisar»,
 * ve todas (y las revisa con sus acciones, sin editar la ficha); con «obras.propias», solo
 * las del propio perfil de artista, y las edita solo mientras sean editables.
 */
class ArtworkPolicy
{
    public function before(User $user): ?bool
    {
        return $user->can(Permisos::OBRAS_TODAS) ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->can(Permisos::OBRAS_REVISAR) || $user->can(Permisos::OBRAS_PROPIAS);
    }

    public function view(User $user, Artwork $artwork): bool
    {
        return $user->can(Permisos::OBRAS_REVISAR) || $this->ownsEditable($user, $artwork);
    }

    /** Un perfil rechazado o desactivado no registra obras nuevas. */
    public function create(User $user): bool
    {
        return $user->can(Permisos::OBRAS_PROPIAS)
            && $user->artist
            && ! in_array($user->artist->status, [Artist::STATUS_RECHAZADO, Artist::STATUS_INACTIVO], true);
    }

    /** Mientras la obra está en revisión o publicada, la gestiona el equipo de ArtHub (§10). */
    public function update(User $user, Artwork $artwork): bool
    {
        return $this->ownsEditable($user, $artwork) && in_array($artwork->status, Artwork::ARTIST_EDITABLE, true);
    }

    /** El artista solo borra obras que aún no envió a revisión. */
    public function delete(User $user, Artwork $artwork): bool
    {
        return $this->ownsEditable($user, $artwork) && $artwork->status === Artwork::STATUS_BORRADOR;
    }

    /** Es de su propio perfil de artista y tiene el permiso de gestionar las suyas. */
    private function ownsEditable(User $user, Artwork $artwork): bool
    {
        return $user->can(Permisos::OBRAS_PROPIAS) && $this->owns($user, $artwork);
    }

    private function owns(User $user, Artwork $artwork): bool
    {
        // Enteros: según el driver, el id leído de la base puede llegar como texto.
        return $user->artist !== null && (int) $artwork->artist_id === (int) $user->artist->id;
    }
}
