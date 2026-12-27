<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Models\Task;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteTaskAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function blockReason(Task $task): ?string
    {
        if ($task->timeSessions()->exists()) {
            return 'Tasks with time-tracking sessions cannot be deleted. Cancel the task instead.';
        }

        if (DB::table('task_time_events')->where('task_id', $task->id)->exists()) {
            return 'Tasks with time-tracking events cannot be deleted. Cancel the task instead.';
        }

        if ($task->comments()->exists()) {
            return 'Tasks with comments or blockers cannot be deleted. Cancel the task instead.';
        }

        if (DB::table('daily_work_report_tasks')->where('task_id', $task->id)->exists()) {
            return 'Tasks referenced in daily work reports cannot be deleted. Cancel the task instead.';
        }

        if ($task->assignments()->whereNotNull('unassigned_at')->exists()) {
            return 'Tasks with reassignment history cannot be deleted. Cancel the task instead.';
        }

        $historyCount = $task->statusHistories()->count();

        if ($historyCount > 1 || ($historyCount === 1 && $task->statusHistories()->whereNotNull('from_status')->exists())) {
            return 'Tasks with status transition history cannot be deleted. Cancel the task instead.';
        }

        return null;
    }

    public function handle(Task $task, User $actor): int
    {
        return DB::transaction(function () use ($task, $actor): int {
            $lockedTask = Task::query()
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            $blockReason = $this->blockReason($lockedTask);

            if ($blockReason !== null) {
                throw new DomainException($blockReason);
            }

            $projectId = (int) $lockedTask->project_id;
            $assigneeIds = $lockedTask->assignments()
                ->pluck('employee_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $snapshot = [
                'project_id' => $projectId,
                'title' => $lockedTask->title,
                'priority' => $lockedTask->priority->value,
                'status' => $lockedTask->status->value,
                'estimated_hours' => $lockedTask->estimated_hours !== null ? (string) $lockedTask->estimated_hours : null,
                'due_date' => $lockedTask->due_date?->toDateString(),
                'assignee_ids' => $assigneeIds,
            ];

            $this->auditLogger->log(
                event: 'task.deleted',
                auditable: $lockedTask,
                oldValues: $snapshot,
                newValues: null,
                actor: $actor,
            );

            // Remove only unused initial assignment and creation history rows while keeping
            // the TaskStatusHistory Eloquent deleting guard intact everywhere else.
            DB::table('task_assignments')->where('task_id', $lockedTask->id)->delete();
            DB::table('task_status_histories')->where('task_id', $lockedTask->id)->delete();

            $lockedTask->delete();

            return $projectId;
        });
    }
}
