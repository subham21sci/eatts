<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskPriority;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class UpdateTaskAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     title: string,
     *     description?: string|null,
     *     priority: string,
     *     estimated_hours?: float|string|null,
     *     due_date?: string|null,
     * }  $data
     */
    public function handle(Task $task, array $data, User $actor): Task
    {
        return DB::transaction(function () use ($task, $data, $actor): Task {
            $oldValues = [
                'title' => $task->title,
                'priority' => $task->priority->value,
                'estimated_hours' => $task->estimated_hours,
                'due_date' => $task->due_date?->toDateString(),
            ];

            $task->update([
                'title' => trim($data['title']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'priority' => TaskPriority::from($data['priority']),
                'estimated_hours' => isset($data['estimated_hours']) && $data['estimated_hours'] !== ''
                    ? $data['estimated_hours']
                    : null,
                'due_date' => $data['due_date'] ?? null,
            ]);

            $this->auditLogger->log(
                event: 'task.updated',
                auditable: $task,
                oldValues: $oldValues,
                newValues: [
                    'title' => $task->title,
                    'priority' => $task->priority->value,
                    'estimated_hours' => $task->estimated_hours,
                    'due_date' => $task->due_date?->toDateString(),
                ],
                actor: $actor,
            );

            return $task->fresh();
        });
    }
}
