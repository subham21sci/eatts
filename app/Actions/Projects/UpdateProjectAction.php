<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class UpdateProjectAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     client_name?: string|null,
     *     status: string,
     *     starts_on?: string|null,
     *     due_on?: string|null,
     * }  $data
     */
    public function handle(Project $project, array $data, User $actor): Project
    {
        return DB::transaction(function () use ($project, $data, $actor): Project {
            $oldValues = [
                'code' => $project->code,
                'name' => $project->name,
                'client_name' => $project->client_name,
                'status' => $project->status->value,
                'starts_on' => $project->starts_on?->toDateString(),
                'due_on' => $project->due_on?->toDateString(),
            ];

            $newStatus = ProjectStatus::from($data['status']);

            $project->update([
                'code' => strtoupper($data['code']),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'client_name' => isset($data['client_name']) ? trim($data['client_name']) : null,
                'status' => $newStatus,
                'starts_on' => $data['starts_on'] ?? null,
                'due_on' => $data['due_on'] ?? null,
                'archived_at' => $newStatus === ProjectStatus::Archived
                    ? ($project->archived_at ?? now('UTC'))
                    : null,
            ]);

            $this->auditLogger->log(
                event: 'project.updated',
                auditable: $project,
                oldValues: $oldValues,
                newValues: [
                    'code' => $project->code,
                    'name' => $project->name,
                    'client_name' => $project->client_name,
                    'status' => $project->status->value,
                    'starts_on' => $project->starts_on?->toDateString(),
                    'due_on' => $project->due_on?->toDateString(),
                ],
                actor: $actor,
            );

            return $project->fresh();
        });
    }
}
