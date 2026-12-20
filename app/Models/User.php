<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Permisos;
use Filament\Panel;
use Filament\Resources\Pages\Page as ResourcePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /** Roles del plan (§5). */
    public const ROLE_ADMIN = 'admin';
    public const ROLE_ARTISTA = 'artista';
    public const ROLE_COMPRADOR = 'comprador';
    public const ROLES = [self::ROLE_ADMIN, self::ROLE_ARTISTA, self::ROLE_COMPRADOR];

    public const ROLE_LABELS = [
        'admin'     => 'Administrador',
        'artista'   => 'Artista',
        'comprador' => 'Comprador',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $attributes = [
        'role'      => self::ROLE_COMPRADOR,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Al desactivar una cuenta se cierran sus sesiones de la API.
        static::updated(function (User $user) {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->tokens()->delete();
            }
        });
    }

    public function artist(): HasOne
    {
        return $this->hasOne(Artist::class);
    }

    /** Rol con sus permisos (users.role = roles.name). */
    public function roleRecord(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role', 'name');
    }

    /** Enlace del sitio para que esta persona cree su contraseña (el mismo que el de recuperación). */
    public function passwordLink(): string
    {
        return config('app.frontend_url').'/restablecer?'.http_build_query([
            'token' => Password::createToken($this), 'email' => $this->getEmailForPasswordReset(),
        ]);
    }

    /** El rol «admin»: tiene todos los permisos y lo usan también las rutas de la API. */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * ¿Tiene este permiso del catálogo (App\Support\Permisos)? Una cuenta desactivada no
     * tiene ninguno. Se usa a través de $user->can('obras.revisar') (ver AppServiceProvider).
     */
    public function hasPermission(string $permiso): bool
    {
        if (! $this->is_active) {
            return false;
        }

        // Si cambió el rol, se vuelve a leer el registro.
        if ($this->relationLoaded('roleRecord') && $this->getRelation('roleRecord')?->name !== $this->role) {
            $this->unsetRelation('roleRecord');
        }

        return (bool) $this->roleRecord?->allows($permiso);
    }

    /**
     * ¿Le corresponde una pantalla de artista? Necesita el permiso «propio»; quien ya gestiona
     * todo (el admin) usa las pantallas del equipo, salvo que también sea artista.
     */
    public function usesArtistScreen(string $own, string $all): bool
    {
        return $this->can($own) && ($this->artist !== null || ! $this->can($all));
    }

    /** Usuarios activos cuyo rol tiene el permiso (por ejemplo, para avisos por correo). */
    public function scopeWithPermission(Builder $query, string $permiso): Builder
    {
        $roles = Role::all()->filter(fn (Role $role) => $role->allows($permiso))->pluck('name');

        return $query->where('is_active', true)->whereIn('role', $roles);
    }

    /** Adónde va al iniciar sesión en el login único: todos al panel único. */
    public function homeUrl(): string
    {
        return url('/panel');
    }

    /**
     * ¿Puede ir a esta ruta del backend después de iniciar sesión? Sirve para respetar
     * el enlace al que iba (por ejemplo, el de un correo) sin mandarlo a un lugar ajeno.
     */
    public function mayVisitPath(string $path): bool
    {
        $path = '/'.ltrim($path, '/');

        if (preg_match('#^/expediente(/|$)#', $path)) {
            return $this->can(Permisos::OBRAS_TODAS) || $this->can(Permisos::OBRAS_PROPIAS);
        }

        if (preg_match('#^/panel(/|$)#', $path) !== 1 || ! $this->canAccessPanel(filament()->getPanel('panel'))) {
            return false;
        }

        // Dentro del panel, solo pantallas que su rol puede abrir (si no, va a su escritorio).
        try {
            $action = app('router')->getRoutes()->match(request()->create($path))->getActionName();
            $page = strtok($action, '@');

            if (is_subclass_of($page, ResourcePage::class)) {
                return $page::getResource()::canAccess();
            }

            return ! method_exists($page, 'canAccess') || $page::canAccess();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Quien solo puede ver sus propias solicitudes y pedidos (el comprador) confirma su correo
     * antes de entrar al panel: también se le asocian por correo. El equipo y los
     * artistas no lo necesitan.
     */
    public function requiresEmailVerification(): bool
    {
        $role = $this->roleRecord;

        return $role !== null && ! $role->isAdmin()
            && array_diff($role->permissions ?? [], [Permisos::SOLICITUDES_PROPIAS, Permisos::PEDIDOS_PROPIOS]) === [];
    }

    /** Entra al panel quien está activo y tiene un rol con al menos un permiso. */
    public function canAccessPanel(Panel $panel): bool
    {
        $role = $this->roleRecord;

        return $this->is_active && $role !== null && ($role->isAdmin() || $role->permissions !== []);
    }
}
