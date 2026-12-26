<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class ArchiveProjectAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Project $project, User $actor): Project
    {
        return DB::transaction(function () use ($project, $actor): Project {
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedProject->status === ProjectStatus::Archived) {
                throw new DomainException('Project is already archived.');
            }

            $oldStatus = $lockedProject->status->value;
            $nowUtc = now('UTC');

            $lockedProject->update([
                'status' => ProjectStatus::Archived,
                'archived_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'project.archived',
                auditable: $lockedProject,
                oldValues: ['status' => $oldStatus],
                newValues: [
                    'status' => ProjectStatus::Archived->value,
                    'archived_at' => $nowUtc->toIso8601String(),
                ],
                actor: $actor,
            );

            return $lockedProject->fresh();
        });
    }
}
