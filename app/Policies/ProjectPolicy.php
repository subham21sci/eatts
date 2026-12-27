<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::ProjectsViewAny->value)
            || $user->can(PermissionName::ProjectsViewAssigned->value);
    }

    public function view(User $user, Project $project): bool
    {
        if ($user->can(PermissionName::ProjectsViewAny->value)) {
            return true;
        }

        if ($project->created_by === $user->id && $user->can(PermissionName::ProjectsCreate->value)) {
            return true;
        }

        $employeeId = $user->employee()->value('id');

        return $employeeId !== null && $project->hasActiveMember($employeeId);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::ProjectsCreate->value);
    }

    public function update(User $user, Project $project): bool
    {
        if (! $user->can(PermissionName::ProjectsUpdate->value)) {
            return false;
        }

        return $this->hasManagementAccess($user, $project);
    }

    public function archive(User $user, Project $project): bool
    {
        if ($project->status === ProjectStatus::Archived) {
            return false;
        }

        if (! $user->can(PermissionName::ProjectsArchive->value)) {
            return false;
        }

        return $this->hasManagementAccess($user, $project);
    }

    public function manageMembers(User $user, Project $project): bool
    {
        if ($project->status === ProjectStatus::Archived) {
            return false;
        }

        if (! $user->can(PermissionName::ProjectsManageMembers->value)) {
            return false;
        }

        return $this->hasManagementAccess($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->can(PermissionName::ProjectsViewAny->value)
            && $user->can(PermissionName::ProjectsArchive->value);
    }

    /**
     * Admins manage all projects; Managers manage only projects they created or actively belong to.
     */
    private function hasManagementAccess(User $user, Project $project): bool
    {
        if ($user->can(PermissionName::ProjectsViewAny->value)) {
            return true;
        }

        if ($project->created_by === $user->id) {
            return true;
        }

        $employeeId = $user->employee()->value('id');

        return $employeeId !== null && $project->hasActiveMember($employeeId);
    }
}
