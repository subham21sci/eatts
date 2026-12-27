<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\TaskTimeSession;
use App\Models\User;

class TaskTimeSessionPolicy
{
    public function trackOwn(User $user): bool
    {
        return $user->can(PermissionName::TimeTrackingTrackOwn->value)
            && $user->employee()->active()->exists();
    }

    public function viewOwn(User $user): bool
    {
        return $user->can(PermissionName::TimeTrackingViewOwn->value)
            && $user->employee()->exists();
    }

    public function viewHistory(User $user): bool
    {
        return $user->can(PermissionName::TimeTrackingViewAny->value)
            || $user->can(PermissionName::TimeTrackingViewTeam->value);
    }

    public function view(User $user, TaskTimeSession $session): bool
    {
        if ($user->can(PermissionName::TimeTrackingViewAny->value)) {
            return true;
        }

        $employeeId = $user->employee()->value('id');

        if ($employeeId !== null && $session->employee_id === $employeeId) {
            return true;
        }

        if ($user->can(PermissionName::TimeTrackingViewTeam->value)) {
            $session->loadMissing('task.project');

            if ($session->task->project->created_by === $user->id) {
                return true;
            }

            return $employeeId !== null && $session->task->project->hasActiveMember($employeeId);
        }

        return false;
    }

    public function update(User $user, TaskTimeSession $session): bool
    {
        return false;
    }

    public function delete(User $user, TaskTimeSession $session): bool
    {
        return false;
    }
}
