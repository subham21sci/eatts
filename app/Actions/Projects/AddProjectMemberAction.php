<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectMemberRole;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class AddProjectMemberAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(
        Project $project,
        Employee $employee,
        ProjectMemberRole $role,
        User $actor,
    ): ProjectMember {
        return DB::transaction(function () use ($project, $employee, $role, $actor): ProjectMember {
            if (! $employee->is_active) {
                throw new DomainException('Inactive employees cannot be added to a project.');
            }

            $alreadyActive = ProjectMember::query()
                ->where('project_id', $project->id)
                ->where('employee_id', $employee->id)
                ->active()
                ->lockForUpdate()
                ->exists();

            if ($alreadyActive) {
                throw new DomainException('This employee is already an active member of the project.');
            }

            $member = ProjectMember::create([
                'project_id' => $project->id,
                'employee_id' => $employee->id,
                'project_role' => $role,
                'added_by' => $actor->id,
                'joined_at' => now('UTC'),
                'active_flag' => 1,
            ]);

            $this->auditLogger->log(
                event: 'project.member_added',
                auditable: $project,
                newValues: [
                    'employee_id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'project_role' => $role->value,
                ],
                actor: $actor,
            );

            return $member->load('employee.user');
        });
    }
}
