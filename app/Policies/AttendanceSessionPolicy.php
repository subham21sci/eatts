<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\AttendanceSession;
use App\Models\User;

class AttendanceSessionPolicy
{
    public function trackOwn(User $user): bool
    {
        return $user->can(PermissionName::AttendanceTrackOwn->value)
            && $user->employee()->active()->exists();
    }

    public function viewOwn(User $user): bool
    {
        return $user->can(PermissionName::AttendanceViewOwn->value)
            && $user->employee()->exists();
    }

    public function viewTeam(User $user): bool
    {
        return $user->can(PermissionName::AttendanceViewAny->value)
            || $user->can(PermissionName::AttendanceViewTeam->value);
    }

    public function view(User $user, AttendanceSession $session): bool
    {
        if ($user->can(PermissionName::AttendanceViewAny->value)) {
            return true;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        if ($viewerEmployeeId !== null && $session->employee_id === $viewerEmployeeId) {
            return true;
        }

        if ($user->can(PermissionName::AttendanceViewTeam->value) && $viewerEmployeeId !== null) {
            $session->loadMissing('employee:id,manager_id');

            return $session->employee->manager_id === $viewerEmployeeId;
        }

        return false;
    }

    public function update(User $user, AttendanceSession $session): bool
    {
        return false;
    }

    public function delete(User $user, AttendanceSession $session): bool
    {
        return false;
    }
}
