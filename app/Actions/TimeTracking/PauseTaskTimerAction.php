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

class PauseTaskTimerAction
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
                throw new DomainException('You do not have an active task timer to pause.');
            }

            if ($session->status !== TaskTimerStatus::Running || $session->current_segment_started_at === null) {
                throw new DomainException('Your task timer is already paused.');
            }

            $nowUtc = now('UTC');
            $segmentSeconds = $this->calculator->elapsedSeconds($session->current_segment_started_at, $nowUtc);
            $accumulated = $session->accumulated_seconds + $segmentSeconds;

            $session->update([
                'status' => TaskTimerStatus::Paused,
                'accumulated_seconds' => $accumulated,
                'current_segment_started_at' => null,
            ]);

            TaskTimeEvent::create([
                'task_time_session_id' => $session->id,
                'employee_id' => $lockedEmployee->id,
                'task_id' => $session->task_id,
                'event_type' => TaskTimeEventType::Paused,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'segment_seconds' => $segmentSeconds,
                    'accumulated_seconds' => $accumulated,
                ],
                'created_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'task_timer.paused',
                auditable: $session,
                newValues: [
                    'segment_seconds' => $segmentSeconds,
                    'accumulated_seconds' => $accumulated,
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
