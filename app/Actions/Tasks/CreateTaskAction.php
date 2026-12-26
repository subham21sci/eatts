<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskStatusHistory;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class CreateTaskAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     title: string,
     *     description?: string|null,
     *     priority: string,
     *     estimated_hours?: float|string|null,
     *     due_date?: string|null,
     *     assignee_ids?: list<int>,
     * }  $data
     */
    public function handle(Project $project, array $data, User $actor): Task
    {
        return DB::transaction(function () use ($project, $data, $actor): Task {
            if ($project->status === ProjectStatus::Archived) {
                throw new DomainException('Cannot create tasks under an archived project.');
            }

            $assigneeIds = array_values(array_unique(array_map('intval', $data['assignee_ids'] ?? [])));

            if ($assigneeIds !== []) {
                $activeMemberIds = ProjectMember::query()
                    ->where('project_id', $project->id)
                    ->active()
                    ->whereIn('employee_id', $assigneeIds)
                    ->pluck('employee_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                $nonMembers = array_diff($assigneeIds, $activeMemberIds);

                if ($nonMembers !== []) {
                    throw new DomainException('Only active project members can be assigned to tasks in this project.');
                }
            }

            $nowUtc = now('UTC');

            $task = Task::create([
                'project_id' => $project->id,
                'title' => trim($data['title']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'priority' => TaskPriority::from($data['priority']),
                'status' => TaskStatus::Todo,
                'estimated_hours' => isset($data['estimated_hours']) && $data['estimated_hours'] !== ''
                    ? $data['estimated_hours']
                    : null,
                'due_date' => $data['due_date'] ?? null,
                'created_by' => $actor->id,
            ]);

            TaskStatusHistory::create([
                'task_id' => $task->id,
                'from_status' => null,
                'to_status' => TaskStatus::Todo,
                'changed_by' => $actor->id,
                'note' => 'Task created.',
                'changed_at' => $nowUtc,
                'created_at' => $nowUtc,
            ]);

            foreach ($assigneeIds as $employeeId) {
                TaskAssignment::create([
                    'task_id' => $task->id,
                    'employee_id' => $employeeId,
                    'assigned_by' => $actor->id,
                    'assigned_at' => $nowUtc,
                    'active_flag' => 1,
                ]);
            }

            $this->auditLogger->log(
                event: 'task.created',
                auditable: $task,
                newValues: [
                    'project_id' => $project->id,
                    'title' => $task->title,
                    'priority' => $task->priority->value,
                    'estimated_hours' => $task->estimated_hours,
                    'due_date' => $task->due_date?->toDateString(),
                    'assignee_ids' => $assigneeIds,
                ],
                actor: $actor,
            );

            return $task->load(['activeAssignments.employee.user', 'project']);
        });
    }
}
