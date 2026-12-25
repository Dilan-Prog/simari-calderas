<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\LogsActivity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Models\Role;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, LogsActivity;

    protected static function logEntityType(): string
    {
        return 'user';
    }

    /**
     * Seguridad de sesiones (R-08, W-01/MOV-01). Se hace en el modelo para que
     * aplique igual desde el panel, la app móvil o cualquier otro camino:
     *  - Cambio de rol → se limpia la caché de permisos (60 min) en ese momento.
     *  - Cambio de contraseña, de rol o suspensión → se revocan los tokens de la
     *    app móvil del usuario (la app recibe 401 y vuelve al login).
     * Solo `suspended` corta el acceso: `inactive` sí entra a la app y al panel
     * (ver Api\Mobile\AuthController::login), así que no revoca.
     */
    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('role_id')) {
                $user->clearPermissionsCache();
            }

            if ($user->wasChanged('password') || $user->wasChanged('role_id')
                || ($user->wasChanged('status') && $user->status === 'suspended')) {
                $user->revokeMobileTokens();
            }
        });
    }

    /** Suspendido: sin acceso al panel web (EnsureUserNotSuspended) ni a la app móvil. */
    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Borra todos los tokens de la app móvil del usuario (los `User` solo
     * reciben tokens con ability `mobile`, emitidos por POST /api/mobile/v1/login).
     */
    public function revokeMobileTokens(): int
    {
        return $this->tokens()->delete();
    }

    /**
     * R-01: solo un administrador puede crear, editar, cambiar la contraseña o
     * borrar a un administrador, y solo él puede asignar un rol administrador.
     * Lo usan UserManageController (panel) y el adaptador móvil de usuarios.
     *
     * @param  self|null  $actor      quien hace el cambio
     * @param  self|null  $target     usuario que se edita (null en altas)
     * @param  mixed      $newRoleId  rol que se quiere asignar (null = no cambia)
     *
     * @throws AuthorizationException si el destino es administrador
     * @throws ValidationException    si el rol pedido es administrador
     */
    public static function ensureCanManage(?self $actor, ?self $target, mixed $newRoleId = null): void
    {
        if ($actor?->isAdmin()) {
            return;
        }

        if ($target?->isAdmin()) {
            throw new AuthorizationException('Solo un administrador puede modificar a otro administrador.');
        }

        if (filled($newRoleId) && Role::isAdminRoleId($newRoleId)) {
            throw ValidationException::withMessages([
                'role_id' => 'Solo un administrador puede asignar el rol Administrador.',
            ]);
        }
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'role_id',
        'first_name',
        'last_name',
        'position',
        'email',
        'phone',
        'password',
        'avatar_url',
        'status',
        'rfc',
        'curp',
        'social_segurity_number',
        'birthdate',
        'notification_toast_seconds',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** Usuarios que reciben también las notificaciones de este usuario ("Notificar también a estos usuarios"). */
    public function notificationCopies(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_notification_copies', 'user_id', 'copy_user_id');
    }

    public function contactEmergency()
    {
        return $this->hasMany(ContactEmergency::class, 'user_id');
    }

    public function hasPermission(string $module, string $action = 'view'): bool
    {
        // Admin siempre tiene acceso a todo
        if ($this->isAdmin()) {
            return true;
        }

        $permissions = $this->rolePermissionsMap();

        return in_array($action, $permissions[$module] ?? [], true);
    }

    /**
     * Permisos del rol agrupados por módulo: ['module' => ['view', 'create', ...], ...].
     * Es la misma fuente que usa hasPermission() (cache por 60 minutos para evitar
     * queries repetidas). No contempla el bypass de administrador: para eso ver
     * permissionsMap().
     */
    public function rolePermissionsMap(): array
    {
        return cache()->remember(
            "user_{$this->id}_permissions",
            now()->addMinutes(60),
            fn() => $this->role?->permissions()
                        ->get(['module', 'action'])
                        ->groupBy('module')
                        ->map(fn($rows) => $rows->pluck('action')->all())
                        ->all() ?? []
        );
    }

    /**
     * Mapa efectivo de permisos (módulo => acciones) tal como lo resuelve
     * hasPermission(): el administrador tiene todos los permisos existentes en
     * el catálogo `permissions`; el resto, los de su rol. Lo consume la API móvil.
     */
    public function permissionsMap(): array
    {
        if ($this->isAdmin()) {
            return Permission::query()
                ->get(['module', 'action'])
                ->groupBy('module')
                ->map(fn($rows) => $rows->pluck('action')->unique()->values()->all())
                ->all();
        }

        return $this->rolePermissionsMap();
    }

    public function isAdmin(): bool
    {
        return $this->role?->isAdmin() ?? false;
    }

    // Limpia el cache de permisos de este usuario
    public function clearPermissionsCache(): void
    {
        cache()->forget("user_{$this->id}_permissions");
    }

    // Accessor para nombre completo
    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    /**
     * La tabla users no tiene columna `name` (usa first_name / last_name), pero varias vistas leen
     * `$user->name` (responsables de negocios, metas, secuencias...). Se expone como nombre completo
     * para que esas vistas muestren el nombre en vez de quedar vacias. Solo lectura: no sirve para consultas SQL.
     */
    public function getNameAttribute(): string
    {
        return trim($this->full_name);
    }
}
