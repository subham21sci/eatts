<?php

declare(strict_types=1);

namespace App\Actions\TimeTracking;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class StartTaskTimerAction
{
    /** @var list<string> */
    public const TRACKABLE_STATUSES = [
        TaskStatus::Todo->value,
        TaskStatus::InProgress->value,
    ];

    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, Task $task, User $actor): TaskTimeSession
    {
        try {
            return DB::transaction(function () use ($employee, $task, $actor): TaskTimeSession {
                $lockedEmployee = Employee::query()
                    ->whereKey($employee->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedEmployee->is_active) {
                    throw new DomainException('Inactive employees cannot track task time.');
                }

                $hasActiveTimer = TaskTimeSession::query()
                    ->where('employee_id', $lockedEmployee->id)
                    ->active()
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveTimer) {
                    throw new DomainException('You already have an active or paused task timer. Stop it or switch tasks instead.');
                }

                $lockedTask = $this->validateTrackableTask($lockedEmployee, $task);

                $nowUtc = now('UTC');
                $workDate = $this->calculator->workDateFor($nowUtc);

                $session = TaskTimeSession::create([
                    'employee_id' => $lockedEmployee->id,
                    'task_id' => $lockedTask->id,
                    'work_date' => $workDate,
                    'status' => TaskTimerStatus::Running,
                    'started_at' => $nowUtc,
                    'ended_at' => null,
                    'accumulated_seconds' => 0,
                    'current_segment_started_at' => $nowUtc,
                    'total_duration_seconds' => 0,
                    'active_flag' => 1,
                ]);

                TaskTimeEvent::create([
                    'task_time_session_id' => $session->id,
                    'employee_id' => $lockedEmployee->id,
                    'task_id' => $lockedTask->id,
                    'event_type' => TaskTimeEventType::Started,
                    'occurred_at' => $nowUtc,
                    'actor_user_id' => $actor->id,
                    'metadata' => ['work_date' => $workDate],
                    'created_at' => $nowUtc,
                ]);

                $this->auditLogger->log(
                    event: 'task_timer.started',
                    auditable: $session,
                    newValues: [
                        'task_id' => $lockedTask->id,
                        'started_at' => $nowUtc->toIso8601String(),
                    ],
                    actor: $actor,
                );

                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee($lockedEmployee, $nowUtc);

                return $session->fresh(['task.project']);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw new DomainException('You already have an active or paused task timer.', previous: $exception);
            }

            throw $exception;
        }
    }

    public function validateTrackableTask(Employee $employee, Task $task): Task
    {
        $lockedTask = Task::query()
            ->with('project')
            ->whereKey($task->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $lockedTask->isAssignedToEmployee($employee->id)) {
            throw new DomainException('You can only track time on tasks actively assigned to you.');
        }

        if ($lockedTask->project->status === ProjectStatus::Archived) {
            throw new DomainException('Cannot track time against tasks in an archived project.');
        }

        if (! in_array($lockedTask->status->value, self::TRACKABLE_STATUSES, true)) {
            throw new DomainException(
                "Cannot track time on a task with status {$lockedTask->status->label()}."
            );
        }

        return $lockedTask;
    }
}
