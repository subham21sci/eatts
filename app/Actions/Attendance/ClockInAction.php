<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Enums\WorkMode;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ClockInAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, User $actor, WorkMode $workMode): AttendanceSession
    {
        try {
            return DB::transaction(function () use ($employee, $actor, $workMode): AttendanceSession {
                $lockedEmployee = Employee::query()
                    ->whereKey($employee->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedEmployee->is_active) {
                    throw new DomainException('Inactive employees cannot clock in.');
                }

                $hasActiveSession = AttendanceSession::query()
                    ->where('employee_id', $lockedEmployee->id)
                    ->active()
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveSession) {
                    throw new DomainException('You already have an active attendance session.');
                }

                $nowUtc = now('UTC');
                $workDate = $this->calculator->workDateFor($nowUtc);

                $session = AttendanceSession::create([
                    'employee_id' => $lockedEmployee->id,
                    'work_date' => $workDate,
                    'work_mode' => $workMode,
                    'status' => AttendanceStatus::ClockedIn,
                    'clocked_in_at' => $nowUtc,
                    'clocked_out_at' => null,
                    'total_break_seconds' => 0,
                    'net_work_seconds' => 0,
                    'active_flag' => 1,
                ]);

                AttendanceEvent::create([
                    'attendance_session_id' => $session->id,
                    'employee_id' => $lockedEmployee->id,
                    'event_type' => AttendanceEventType::ClockIn,
                    'source' => AttendanceEventSource::Employee,
                    'occurred_at' => $nowUtc,
                    'actor_user_id' => $actor->id,
                    'metadata' => [
                        'work_mode' => $workMode->value,
                        'work_date' => $workDate,
                    ],
                    'created_at' => $nowUtc,
                ]);

                $this->auditLogger->log(
                    event: 'attendance.clock_in',
                    auditable: $session,
                    newValues: [
                        'work_mode' => $workMode->value,
                        'work_date' => $workDate,
                        'clocked_in_at' => $nowUtc->toIso8601String(),
                    ],
                    actor: $actor,
                );

                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee($lockedEmployee, $nowUtc);

                return $session->fresh(['breaks', 'activeBreak']);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueConstraintViolation($exception)) {
                throw new DomainException('You already have an active attendance session.', previous: $exception);
            }

            throw $exception;
        }
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true);
    }
}
