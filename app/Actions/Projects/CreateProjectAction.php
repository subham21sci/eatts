<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CreateProjectAction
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
    public function handle(array $data, User $actor): Project
    {
        return DB::transaction(function () use ($data, $actor): Project {
            $status = ProjectStatus::from($data['status']);

            $project = Project::create([
                'code' => strtoupper($data['code']),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'client_name' => isset($data['client_name']) ? trim($data['client_name']) : null,
                'status' => $status,
                'starts_on' => $data['starts_on'] ?? null,
                'due_on' => $data['due_on'] ?? null,
                'created_by' => $actor->id,
                'archived_at' => $status === ProjectStatus::Archived ? now('UTC') : null,
            ]);

            $creatorEmployee = $actor->employee()->active()->first();

            if ($creatorEmployee !== null) {
                ProjectMember::create([
                    'project_id' => $project->id,
                    'employee_id' => $creatorEmployee->id,
                    'project_role' => ProjectMemberRole::Lead,
                    'added_by' => $actor->id,
                    'joined_at' => now('UTC'),
                    'active_flag' => 1,
                ]);
            }

            $this->auditLogger->log(
                event: 'project.created',
                auditable: $project,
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

            return $project;
        });
    }
}
