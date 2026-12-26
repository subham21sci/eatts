<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class RemoveProjectMemberAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Project $project, ProjectMember $member, User $actor): ProjectMember
    {
        return DB::transaction(function () use ($project, $member, $actor): ProjectMember {
            $lockedMember = ProjectMember::query()
                ->with('employee')
                ->where('project_id', $project->id)
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->active_flag === null) {
                throw new DomainException('This member has already been removed from the project.');
            }

            // Approved rule (Option A): block removal while employee has open assigned tasks in this project.
            $openAssignedTasksCount = TaskAssignment::query()
                ->where('employee_id', $lockedMember->employee_id)
                ->active()
                ->whereHas('task', function ($query) use ($project): void {
                    $query->where('project_id', $project->id)
                        ->whereIn('status', [
                            TaskStatus::Todo->value,
                            TaskStatus::InProgress->value,
                            TaskStatus::Blocked->value,
                        ]);
                })
                ->count();

            if ($openAssignedTasksCount > 0) {
                throw new DomainException(
                    "Cannot remove {$lockedMember->employee->employee_code} while they have {$openAssignedTasksCount} open task(s) in this project. Reassign or close those tasks first."
                );
            }

            $nowUtc = now('UTC');

            $lockedMember->update([
                'removed_at' => $nowUtc,
                'active_flag' => null,
            ]);

            $this->auditLogger->log(
                event: 'project.member_removed',
                auditable: $project,
                oldValues: [
                    'employee_id' => $lockedMember->employee_id,
                    'employee_code' => $lockedMember->employee->employee_code,
                    'project_role' => $lockedMember->project_role->value,
                ],
                newValues: [
                    'removed_at' => $nowUtc->toIso8601String(),
                ],
                actor: $actor,
            );

            return $lockedMember->fresh();
        });
    }
}
