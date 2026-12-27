<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class ClockOutAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, User $actor): AttendanceSession
    {
        return DB::transaction(function () use ($employee, $actor): AttendanceSession {
            $lockedEmployee = Employee::query()
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            $session = AttendanceSession::query()
                ->where('employee_id', $lockedEmployee->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $session instanceof AttendanceSession) {
                throw new DomainException('You do not have an active attendance session to clock out from.');
            }

            $hasActiveBreak = BreakSession::query()
                ->where('attendance_session_id', $session->id)
                ->active()
                ->lockForUpdate()
                ->exists();

            // Approved rule (Option B): block clock-out until the active break is ended manually.
            if ($hasActiveBreak) {
                throw new DomainException('You must end your active break before clocking out.');
            }

            $nowUtc = now('UTC');
            $totalBreakSeconds = (int) BreakSession::query()
                ->where('attendance_session_id', $session->id)
                ->whereNotNull('ended_at')
                ->sum('duration_seconds');

            $netWorkSeconds = $this->calculator->netWorkSeconds(
                $session->clocked_in_at,
                $nowUtc,
                $totalBreakSeconds,
            );

            $session->update([
                'status' => AttendanceStatus::ClockedOut,
                'clocked_out_at' => $nowUtc,
                'total_break_seconds' => $totalBreakSeconds,
                'net_work_seconds' => $netWorkSeconds,
                'active_flag' => null,
            ]);

            AttendanceEvent::create([
                'attendance_session_id' => $session->id,
                'employee_id' => $lockedEmployee->id,
                'event_type' => AttendanceEventType::ClockOut,
                'source' => AttendanceEventSource::Employee,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'total_break_seconds' => $totalBreakSeconds,
                    'net_work_seconds' => $netWorkSeconds,
                ],
                'created_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'attendance.clock_out',
                auditable: $session,
                newValues: [
                    'clocked_out_at' => $nowUtc->toIso8601String(),
                    'total_break_seconds' => $totalBreakSeconds,
                    'net_work_seconds' => $netWorkSeconds,
                ],
                actor: $actor,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $lockedEmployee,
                $session->clocked_in_at,
                $nowUtc,
            );

            return $session->fresh(['breaks']);
        });
    }
}
