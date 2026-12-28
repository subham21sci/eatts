<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskCommentType;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class TransitionTaskStatusAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly AttendanceCalculator $calculator,
    ) {}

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

            if ($isReopening && ($cleanNote === null || $cleanNote === '')) {
                throw new DomainException('A reason is required when reopening a completed or cancelled task.');
            }

            if ($toStatus === TaskStatus::Cancelled && ! $actor->can('cancel', $lockedTask)) {
                throw new DomainException('Only a Manager or Admin may cancel a task.');
            }

            $nowUtc = now('UTC');
            $isClosing = in_array($toStatus, [TaskStatus::Completed, TaskStatus::Cancelled], true);
            $autoStoppedTimers = 0;

            if ($isClosing) {
                $activeSessions = TaskTimeSession::query()
                    ->where('task_id', $lockedTask->id)
                    ->active()
                    ->lockForUpdate()
                    ->get();

                $dispatcher = app(DailyWorkReportEventDispatcher::class);

                foreach ($activeSessions as $session) {
                    $finalSegmentSeconds = 0;

                    if ($session->status === TaskTimerStatus::Running && $session->current_segment_started_at !== null) {
                        $finalSegmentSeconds = $this->calculator->elapsedSeconds($session->current_segment_started_at, $nowUtc);
                    }

                    $totalSeconds = $session->accumulated_seconds + $finalSegmentSeconds;

                    $session->update([
                        'status' => TaskTimerStatus::Stopped,
                        'ended_at' => $nowUtc,
                        'accumulated_seconds' => $totalSeconds,
                        'current_segment_started_at' => null,
                        'total_duration_seconds' => $totalSeconds,
                        'active_flag' => null,
                    ]);

                    TaskTimeEvent::create([
                        'task_time_session_id' => $session->id,
                        'employee_id' => $session->employee_id,
                        'task_id' => $lockedTask->id,
                        'event_type' => TaskTimeEventType::Stopped,
                        'occurred_at' => $nowUtc,
                        'actor_user_id' => $actor->id,
                        'metadata' => [
                            'reason' => "task_{$toStatus->value}",
                            'final_segment_seconds' => $finalSegmentSeconds,
                            'total_duration_seconds' => $totalSeconds,
                        ],
                        'created_at' => $nowUtc,
                    ]);

                    $this->auditLogger->log(
                        event: 'task_timer.stopped',
                        auditable: $session,
                        newValues: [
                            'ended_at' => $nowUtc->toIso8601String(),
                            'total_duration_seconds' => $totalSeconds,
                            'reason' => "task_{$toStatus->value}",
                        ],
                        actor: $actor,
                    );

                    $dispatcher->refreshForEmployee(
                        (int) $session->employee_id,
                        $session->started_at,
                        $nowUtc,
                    );

                    $autoStoppedTimers++;
                }
            }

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

            $newValues = [
                'status' => $toStatus->value,
                'note' => $cleanNote,
            ];

            if ($autoStoppedTimers > 0) {
                $newValues['auto_stopped_timers'] = $autoStoppedTimers;
            }

            $this->auditLogger->log(
                event: $isReopening ? 'task.reopened' : 'task.status_changed',
                auditable: $lockedTask,
                oldValues: ['status' => $fromStatus->value],
                newValues: $newValues,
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
