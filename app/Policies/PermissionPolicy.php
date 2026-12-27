<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Permission;
use App\Models\User;

class PermissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::PermissionsView->value);
    }

    public function view(User $user, Permission $permission): bool
    {
        return $user->can(PermissionName::PermissionsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::PermissionsCreate->value);
    }

    public function update(User $user, Permission $permission): bool
    {
        if (! $user->can(PermissionName::PermissionsEdit->value)) {
            return false;
        }

        if ($permission->isProtectedSystemPermission()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function deactivate(User $user, Permission $permission): bool
    {
        if (! $user->can(PermissionName::PermissionsDeactivate->value)) {
            return false;
        }

        if (! $permission->isActive()) {
            return false;
        }

        if ($permission->isProtectedSystemPermission()) {
            return false;
        }

        return true;
    }

    public function activate(User $user, Permission $permission): bool
    {
        if (! $user->can(PermissionName::PermissionsDeactivate->value)) {
            return false;
        }

        if ($permission->isActive()) {
            return false;
        }

        if ($permission->isProtectedSystemPermission()) {
            return $user->isSuperAdmin();
        }

        return true;
    }

    public function delete(User $user, Permission $permission): bool
    {
        return false;
    }
}
