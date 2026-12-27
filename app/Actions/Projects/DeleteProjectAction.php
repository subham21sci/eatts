<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteProjectAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function blockReason(Project $project): ?string
    {
        if ($project->tasks()->exists()) {
            return 'Projects that contain tasks cannot be deleted. Archive the project instead.';
        }

        return null;
    }

    public function handle(Project $project, User $actor): void
    {
        DB::transaction(function () use ($project, $actor): void {
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $blockReason = $this->blockReason($lockedProject);

            if ($blockReason !== null) {
                throw new DomainException($blockReason);
            }

            $memberEmployeeIds = $lockedProject->members()
                ->pluck('employee_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $snapshot = [
                'code' => $lockedProject->code,
                'name' => $lockedProject->name,
                'client_name' => $lockedProject->client_name,
                'status' => $lockedProject->status->value,
                'starts_on' => $lockedProject->starts_on?->toDateString(),
                'due_on' => $lockedProject->due_on?->toDateString(),
                'member_employee_ids' => $memberEmployeeIds,
            ];

            $this->auditLogger->log(
                event: 'project.deleted',
                auditable: $lockedProject,
                oldValues: $snapshot,
                newValues: null,
                actor: $actor,
            );

            $lockedProject->members()->delete();
            $lockedProject->delete();
        });
    }
}
