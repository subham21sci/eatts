<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

class TaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::TasksViewAny->value)
            || $user->can(PermissionName::TasksViewAssigned->value);
    }

    public function view(User $user, Task $task): bool
    {
        if ($user->can(PermissionName::TasksViewAny->value)) {
            return true;
        }

        $task->loadMissing('project');

        if ($this->managesProject($user, $task->project)) {
            return true;
        }

        $employeeId = $user->employee()->value('id');

        return $employeeId !== null && $task->isAssignedToEmployee($employeeId);
    }

    public function createIn(User $user, Project $project): bool
    {
        if (! $user->can(PermissionName::TasksCreate->value)) {
            return false;
        }

        return $this->managesProject($user, $project);
    }

    public function update(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksUpdate->value)) {
            return false;
        }

        $task->loadMissing('project');

        return $this->managesProject($user, $task->project);
    }

    public function assign(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksAssign->value)) {
            return false;
        }

        $task->loadMissing('project');

        return $this->managesProject($user, $task->project);
    }

    public function updateStatus(User $user, Task $task): bool
    {
        $task->loadMissing('project');

        if ($this->managesProject($user, $task->project)) {
            return true;
        }

        if (! $user->can(PermissionName::TasksUpdateOwnStatus->value)) {
            return false;
        }

        $employeeId = $user->employee()->value('id');

        return $employeeId !== null && $task->isAssignedToEmployee($employeeId);
    }

    public function cancel(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksCancel->value)) {
            return false;
        }

        $task->loadMissing('project');

        return $this->managesProject($user, $task->project);
    }

    public function reopen(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksReopen->value)) {
            return false;
        }

        $task->loadMissing('project');

        return $this->managesProject($user, $task->project);
    }

    public function comment(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksComment->value)) {
            return false;
        }

        return $this->view($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        if (! $user->can(PermissionName::TasksCancel->value)) {
            return false;
        }

        $task->loadMissing('project');

        return $this->managesProject($user, $task->project);
    }

    private function managesProject(User $user, Project $project): bool
    {
        if ($user->can(PermissionName::TasksViewAny->value)) {
            return true;
        }

        if (! $user->can(PermissionName::TasksCreate->value)) {
            return false;
        }

        if ($project->created_by === $user->id) {
            return true;
        }

        $employeeId = $user->employee()->value('id');

        return $employeeId !== null && $project->hasActiveMember($employeeId);
    }
}
