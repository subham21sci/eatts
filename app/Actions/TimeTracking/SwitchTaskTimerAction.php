<?php

declare(strict_types=1);

namespace App\Actions\TimeTracking;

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
use Illuminate\Support\Facades\DB;

class SwitchTaskTimerAction
{
    public function __construct(
        private readonly StartTaskTimerAction $startAction,
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, Task $targetTask, User $actor): TaskTimeSession
    {
        return DB::transaction(function () use ($employee, $targetTask, $actor): TaskTimeSession {
            $lockedEmployee = Employee::query()
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedEmployee->is_active) {
                throw new DomainException('Inactive employees cannot track task time.');
            }

            $currentSession = TaskTimeSession::query()
                ->where('employee_id', $lockedEmployee->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $currentSession instanceof TaskTimeSession) {
                throw new DomainException('No active task timer found to switch from.');
            }

            if ($currentSession->task_id === $targetTask->id) {
                throw new DomainException('You are already tracking this task.');
            }

            // Validate target BEFORE stopping current session so a failure never loses the active timer.
            $validatedTarget = $this->startAction->validateTrackableTask($lockedEmployee, $targetTask);

            $nowUtc = now('UTC');
            $finalSegmentSeconds = 0;

            if ($currentSession->status === TaskTimerStatus::Running && $currentSession->current_segment_started_at !== null) {
                $finalSegmentSeconds = $this->calculator->elapsedSeconds($currentSession->current_segment_started_at, $nowUtc);
            }

            $previousTotal = $currentSession->accumulated_seconds + $finalSegmentSeconds;

            $currentSession->update([
                'status' => TaskTimerStatus::Stopped,
                'ended_at' => $nowUtc,
                'accumulated_seconds' => $previousTotal,
                'current_segment_started_at' => null,
                'total_duration_seconds' => $previousTotal,
                'active_flag' => null,
            ]);

            $workDate = $this->calculator->workDateFor($nowUtc);

            $newSession = TaskTimeSession::create([
                'employee_id' => $lockedEmployee->id,
                'task_id' => $validatedTarget->id,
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
                'task_time_session_id' => $currentSession->id,
                'employee_id' => $lockedEmployee->id,
                'task_id' => $currentSession->task_id,
                'event_type' => TaskTimeEventType::Switched,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'final_segment_seconds' => $finalSegmentSeconds,
                    'total_duration_seconds' => $previousTotal,
                    'switched_to_task_id' => $validatedTarget->id,
                    'switched_to_session_id' => $newSession->id,
                ],
                'created_at' => $nowUtc,
            ]);

            TaskTimeEvent::create([
                'task_time_session_id' => $newSession->id,
                'employee_id' => $lockedEmployee->id,
                'task_id' => $validatedTarget->id,
                'event_type' => TaskTimeEventType::Started,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'switched_from_task_id' => $currentSession->task_id,
                    'switched_from_session_id' => $currentSession->id,
                ],
                'created_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'task_timer.switched',
                auditable: $newSession,
                oldValues: [
                    'session_id' => $currentSession->id,
                    'task_id' => $currentSession->task_id,
                    'total_duration_seconds' => $previousTotal,
                ],
                newValues: [
                    'session_id' => $newSession->id,
                    'task_id' => $validatedTarget->id,
                ],
                actor: $actor,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $lockedEmployee,
                $currentSession->started_at,
                $nowUtc,
            );

            return $newSession->fresh(['task.project']);
        });
    }
}
