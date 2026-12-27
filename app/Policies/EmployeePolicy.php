<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::EmployeesViewAny->value)
            || $user->can(PermissionName::EmployeesViewTeam->value);
    }

    public function view(User $user, Employee $employee): bool
    {
        if ($user->can(PermissionName::EmployeesViewAny->value)) {
            return true;
        }

        if ($employee->user_id === $user->id) {
            return true;
        }

        if ($user->can(PermissionName::EmployeesViewTeam->value)) {
            $managerEmployeeId = $user->employee()->value('id');

            return $managerEmployeeId !== null && $employee->manager_id === $managerEmployeeId;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::EmployeesCreate->value);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can(PermissionName::EmployeesUpdate->value);
    }

    public function deactivate(User $user, Employee $employee): bool
    {
        if (! $user->can(PermissionName::EmployeesDeactivate->value)) {
            return false;
        }

        if (! $employee->is_active || $employee->user_id === $user->id) {
            return false;
        }

        $employee->loadMissing('user.roles');

        if ($employee->user->isSuperAdmin() && ! $user->isSuperAdmin()) {
            return false;
        }

        return true;
    }

    public function delete(User $user, Employee $employee): bool
    {
        return false;
    }

    public function assignRole(User $user, RoleName|string $role): bool
    {
        $roleName = $role instanceof RoleName ? $role->value : $role;

        if ($roleName === 'super_admin') {
            return $user->isSuperAdmin();
        }

        return $user->can(PermissionName::UserAccessManage->value);
    }
}
