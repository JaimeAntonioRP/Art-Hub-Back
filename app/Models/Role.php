<?php

namespace App\Models;

use App\Support\Permisos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rol del panel único: un nombre y la lista de permisos del catálogo (App\Support\Permisos).
 * Cada usuario tiene un rol (users.role = roles.name).
 *
 * Los roles del sistema (admin, artista, comprador) no se borran ni se renombran: el registro
 * público y el login dependen de ellos. El admin tiene siempre todos los permisos, para que
 * nadie pueda dejar el panel sin un rol que lo administre.
 */
class Role extends Model
{
    public const SYSTEM = [User::ROLE_ADMIN, User::ROLE_ARTISTA, User::ROLE_COMPRADOR];

    /** Permisos con los que nacen los roles del sistema (los mismos accesos que tenían sus paneles). */
    public const DEFAULTS = [
        User::ROLE_ARTISTA   => [Permisos::OBRAS_PROPIAS, Permisos::PERFIL_ARTISTA, Permisos::VENTAS_PROPIAS, Permisos::CITAS_PROPIAS],
        User::ROLE_COMPRADOR => [Permisos::SOLICITUDES_PROPIAS, Permisos::PEDIDOS_PROPIOS],
    ];

    protected $fillable = ['name', 'label', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    protected static function booted(): void
    {
        // Solo se guardan permisos que existen en el catálogo.
        static::saving(function (Role $role) {
            $role->permissions = array_values(array_intersect(Permisos::all(), $role->permissions ?? []));
        });
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'name');
    }

    public function isSystem(): bool
    {
        return in_array($this->name, self::SYSTEM, true);
    }

    public function isAdmin(): bool
    {
        return $this->name === User::ROLE_ADMIN;
    }

    public function allows(string $permiso): bool
    {
        return $this->isAdmin() || in_array($permiso, $this->permissions ?? [], true);
    }

    /** @return array<string, string> nombre → etiqueta, para los selectores. */
    public static function options(): array
    {
        return static::orderBy('id')->pluck('label', 'name')->all();
    }
}
