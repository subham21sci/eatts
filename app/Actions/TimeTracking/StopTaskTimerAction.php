<?php

declare(strict_types=1);

namespace App\Actions\TimeTracking;

use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class StopTaskTimerAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, User $actor): TaskTimeSession
    {
        return DB::transaction(function () use ($employee, $actor): TaskTimeSession {
            $lockedEmployee = Employee::query()
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $session = TaskTimeSession::query()
                ->where('employee_id', $lockedEmployee->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $session instanceof TaskTimeSession) {
                throw new DomainException('You do not have an active or paused task timer to stop.');
            }

            $nowUtc = now('UTC');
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
                'employee_id' => $lockedEmployee->id,
                'task_id' => $session->task_id,
                'event_type' => TaskTimeEventType::Stopped,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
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
                ],
                actor: $actor,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $lockedEmployee,
                $session->started_at,
                $nowUtc,
            );

            return $session->fresh(['task.project']);
        });
    }
}
