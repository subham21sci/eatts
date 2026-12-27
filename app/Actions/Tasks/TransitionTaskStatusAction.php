<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskCommentType;
use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class TransitionTaskStatusAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(
        Task $task,
        TaskStatus $toStatus,
        User $actor,
        ?string $note = null,
    ): Task {
        return DB::transaction(function () use ($task, $toStatus, $actor, $note): Task {
            $lockedTask = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();
            $fromStatus = $lockedTask->status;
            $cleanNote = $note !== null ? trim($note) : null;

            if ($fromStatus === $toStatus) {
                throw new DomainException("Task is already marked as {$toStatus->label()}.");
            }

            if ($toStatus === TaskStatus::Blocked && ($cleanNote === null || $cleanNote === '')) {
                throw new DomainException('A blocker explanation is required when marking a task as blocked.');
            }

            $isReopening = in_array($fromStatus, [TaskStatus::Completed, TaskStatus::Cancelled], true)
                && ! in_array($toStatus, [TaskStatus::Completed, TaskStatus::Cancelled], true);

            if ($isReopening && ! $actor->can('reopen', $lockedTask)) {
                throw new DomainException('Only a Manager or Admin may reopen a completed or cancelled task.');
            }

            if ($toStatus === TaskStatus::Cancelled && ! $actor->can('cancel', $lockedTask)) {
                throw new DomainException('Only a Manager or Admin may cancel a task.');
            }

            $nowUtc = now('UTC');

            $lockedTask->update([
                'status' => $toStatus,
                'completed_at' => $toStatus === TaskStatus::Completed ? $nowUtc : null,
                'cancelled_at' => $toStatus === TaskStatus::Cancelled ? $nowUtc : null,
            ]);

            TaskStatusHistory::create([
                'task_id' => $lockedTask->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'changed_by' => $actor->id,
                'note' => $cleanNote !== '' ? $cleanNote : null,
                'changed_at' => $nowUtc,
                'created_at' => $nowUtc,
            ]);

            if ($toStatus === TaskStatus::Blocked && $cleanNote !== null && $cleanNote !== '') {
                TaskComment::create([
                    'task_id' => $lockedTask->id,
                    'author_user_id' => $actor->id,
                    'comment_type' => TaskCommentType::Blocker,
                    'body' => $cleanNote,
                ]);
            }

            $this->auditLogger->log(
                event: $isReopening ? 'task.reopened' : 'task.status_changed',
                auditable: $lockedTask,
                oldValues: ['status' => $fromStatus->value],
                newValues: [
                    'status' => $toStatus->value,
                    'note' => $cleanNote,
                ],
                actor: $actor,
            );

            $actorEmployeeId = $actor->employee()->value('id');
            if ($actorEmployeeId !== null) {
                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee((int) $actorEmployeeId, $nowUtc);
            }

            return $lockedTask->fresh();
        });
    }
}
