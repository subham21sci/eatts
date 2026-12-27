<?php

declare(strict_types=1);

namespace App\Actions\TimeTracking;

use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class ResumeTaskTimerAction
{
    public function __construct(
        private readonly StartTaskTimerAction $startAction,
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
                ->with('task.project')
                ->where('employee_id', $lockedEmployee->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $session instanceof TaskTimeSession) {
                throw new DomainException('You do not have a paused task timer to resume.');
            }

            if ($session->status !== TaskTimerStatus::Paused) {
                throw new DomainException('Your task timer is already running.');
            }

            $this->startAction->validateTrackableTask($lockedEmployee, $session->task);

            $nowUtc = now('UTC');

            $session->update([
                'status' => TaskTimerStatus::Running,
                'current_segment_started_at' => $nowUtc,
            ]);

            TaskTimeEvent::create([
                'task_time_session_id' => $session->id,
                'employee_id' => $lockedEmployee->id,
                'task_id' => $session->task_id,
                'event_type' => TaskTimeEventType::Resumed,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => ['accumulated_seconds' => $session->accumulated_seconds],
                'created_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'task_timer.resumed',
                auditable: $session,
                newValues: ['resumed_at' => $nowUtc->toIso8601String()],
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
