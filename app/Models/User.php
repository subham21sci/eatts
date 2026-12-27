<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use BackedEnum;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Contracts\Role as RoleContract;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;
use TypeError;

use function Illuminate\Support\enum_value;

#[Fillable(['name', 'email', 'password', 'is_active', 'deactivated_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<Employee, $this>
     */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function isAccountActive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->relationLoaded('employee')) {
            return $this->employee === null || $this->employee->is_active;
        }

        $employee = $this->employee()->select(['id', 'user_id', 'is_active'])->first();

        return $employee === null || $employee->is_active;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    /**
     * Active roles assigned to this user (optionally scoped by guard).
     * Underlying $this->roles relation remains unfiltered for admin/history inspection.
     *
     * @return EloquentCollection<int, Role>
     */
    public function getActiveRoles(?string $guard = null): EloquentCollection
    {
        $this->loadMissing('roles');

        /** @var EloquentCollection<int, Role> $roles */
        $roles = $this->roles
            ->filter(fn (RoleContract $role): bool => $this->isRoleActive($role))
            ->when(
                $guard !== null,
                fn (EloquentCollection $collection): EloquentCollection => $collection->where('guard_name', $guard),
            )
            ->values();

        return $roles;
    }

    /**
     * @return Collection<int, string>
     */
    public function getRoleNames(): Collection
    {
        return $this->getActiveRoles()->pluck('name')->values();
    }

    /**
     * Determine if the user has (one of) the given ACTIVE role(s).
     *
     * @param  string|int|array<mixed>|RoleContract|Collection<int, mixed>|BackedEnum  $roles
     */
    public function hasRole($roles, ?string $guard = null): bool
    {
        $activeRoles = $this->getActiveRoles($guard);

        if (is_string($roles) && str_contains($roles, '|')) {
            $roles = $this->convertPipeToArray($roles);
        }

        if ($roles instanceof BackedEnum) {
            $value = $roles->value;

            if (is_int($value)) {
                return $this->hasRole($value, $guard);
            }

            return $activeRoles
                ->pluck('name')
                ->contains(fn ($name): bool => enum_value($name) == $value);
        }

        if (is_int($roles) || PermissionRegistrar::isUid($roles)) {
            $key = (new ($this->getRoleClass())())->getKeyName();

            return $activeRoles->contains($key, $roles);
        }

        if (is_string($roles)) {
            return $activeRoles->contains('name', $roles);
        }

        if ($roles instanceof RoleContract) {
            return $this->isRoleActive($roles)
                && $activeRoles->contains($roles->getKeyName(), $roles->getKey());
        }

        if (is_array($roles)) {
            foreach ($roles as $role) {
                if ($this->hasRole($role, $guard)) {
                    return true;
                }
            }

            return false;
        }

        if ($roles instanceof EloquentCollection) {
            return $roles
                ->filter(fn ($role): bool => $this->isRoleActive($role))
                ->intersect($activeRoles)
                ->isNotEmpty();
        }

        if ($roles instanceof Collection) {
            return $this->hasRole($roles->all(), $guard);
        }

        throw new TypeError('Unsupported type for $roles parameter to hasRole().');
    }

    /**
     * Determine if the user may perform the given permission (active only).
     *
     * @param  string|int|PermissionContract|BackedEnum  $permission
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        if ($this->getWildcardClass()) {
            return $this->hasWildcardPermission($permission, $guardName);
        }

        $permission = $this->filterPermission($permission, $guardName);

        if (! $this->isPermissionActive($permission)) {
            return false;
        }

        return $this->hasDirectPermission($permission) || $this->hasPermissionViaRole($permission);
    }

    /**
     * Determine if the user has the given ACTIVE direct permission.
     *
     * @param  string|int|PermissionContract|BackedEnum  $permission
     */
    public function hasDirectPermission($permission): bool
    {
        $permission = $this->filterPermission($permission);

        if (! $this->isPermissionActive($permission)) {
            return false;
        }

        return $this->loadMissing('permissions')->permissions
            ->contains(fn (PermissionContract $assigned): bool => $this->isPermissionActive($assigned)
                && $assigned->getKey() === $permission->getKey());
    }

    /**
     * Determine if the user has the given ACTIVE permission via an ACTIVE role.
     */
    public function hasPermissionViaRole(PermissionContract $permission): bool
    {
        if (! $this->isPermissionActive($permission)) {
            return false;
        }

        $activeRolesWithPermission = $permission->roles
            ->filter(fn (RoleContract $role): bool => $this->isRoleActive($role));

        if ($activeRolesWithPermission->isEmpty()) {
            return false;
        }

        return $this->hasRole($activeRolesWithPermission);
    }

    /**
     * Return all ACTIVE permissions granted via ACTIVE roles.
     *
     * @return Collection<int, Permission>
     */
    public function getPermissionsViaRoles(): Collection
    {
        $this->loadMissing('roles', 'roles.permissions');

        return $this->getActiveRoles()
            ->flatMap(fn (Role $role) => $role->permissions)
            ->filter(fn (PermissionContract $permission): bool => $this->isPermissionActive($permission))
            ->unique(fn (PermissionContract $permission) => $permission->getKey())
            ->sortBy('name')
            ->values();
    }

    /**
     * Return all effective permissions: union of ACTIVE direct permissions
     * and ACTIVE permissions inherited through ACTIVE roles.
     *
     * @return Collection<int, Permission>
     */
    public function getAllPermissions(): Collection
    {
        $this->loadMissing('permissions');

        $directPermissions = $this->permissions
            ->filter(fn (PermissionContract $permission): bool => $this->isPermissionActive($permission));

        return $directPermissions
            ->merge($this->getPermissionsViaRoles())
            ->unique(fn (PermissionContract $permission) => $permission->getKey())
            ->sortBy('name')
            ->values();
    }

    private function isRoleActive(mixed $role): bool
    {
        if ($role instanceof Role) {
            return $role->isActive();
        }

        if ($role instanceof RoleContract) {
            return (bool) ($role->getAttribute('is_active') ?? true);
        }

        return false;
    }

    private function isPermissionActive(mixed $permission): bool
    {
        if ($permission instanceof Permission) {
            return $permission->isActive();
        }

        if ($permission instanceof PermissionContract) {
            return (bool) ($permission->getAttribute('is_active') ?? true);
        }

        return false;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
