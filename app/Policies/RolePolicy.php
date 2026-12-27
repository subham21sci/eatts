<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::RolesView->value);
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can(PermissionName::RolesView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::RolesCreate->value);
    }

    public function update(User $user, Role $role): bool
    {
        if (! $user->can(PermissionName::RolesEdit->value)) {
            return false;
        }

        if ($role->isProtectedSystemRole()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function syncPermissions(User $user, Role $role): bool
    {
        if (! $user->can(PermissionName::RolesEdit->value)) {
            return false;
        }

        if ($role->isProtectedSystemRole()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function deactivate(User $user, Role $role): bool
    {
        if (! $user->can(PermissionName::RolesDeactivate->value)) {
            return false;
        }

        if (! $role->isActive()) {
            return false;
        }

        if ($role->isProtectedSystemRole()) {
            return false;
        }

        return true;
    }

    public function activate(User $user, Role $role): bool
    {
        if (! $user->can(PermissionName::RolesDeactivate->value)) {
            return false;
        }

        if ($role->isActive()) {
            return false;
        }

        if ($role->isProtectedSystemRole()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function delete(User $user, Role $role): bool
    {
        return false;
    }
}
