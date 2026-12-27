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

class EndBreakAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Employee $employee, User $actor): BreakSession
    {
        return DB::transaction(function () use ($employee, $actor): BreakSession {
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
                throw new DomainException('You do not have an active attendance session.');
            }

            $break = BreakSession::query()
                ->where('attendance_session_id', $session->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if (! $break instanceof BreakSession) {
                throw new DomainException('You do not have an active break to end.');
            }

            $nowUtc = now('UTC');
            $durationSeconds = $this->calculator->elapsedSeconds($break->started_at, $nowUtc);

            $break->update([
                'ended_at' => $nowUtc,
                'duration_seconds' => $durationSeconds,
                'active_flag' => null,
            ]);

            $totalBreakSeconds = (int) BreakSession::query()
                ->where('attendance_session_id', $session->id)
                ->whereNotNull('ended_at')
                ->sum('duration_seconds');

            $session->update([
                'status' => AttendanceStatus::ClockedIn,
                'total_break_seconds' => $totalBreakSeconds,
            ]);

            AttendanceEvent::create([
                'attendance_session_id' => $session->id,
                'employee_id' => $lockedEmployee->id,
                'event_type' => AttendanceEventType::BreakEnd,
                'source' => AttendanceEventSource::Employee,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $actor->id,
                'metadata' => [
                    'break_session_id' => $break->id,
                    'duration_seconds' => $durationSeconds,
                    'total_break_seconds' => $totalBreakSeconds,
                ],
                'created_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: 'attendance.break_end',
                auditable: $break,
                newValues: [
                    'attendance_session_id' => $session->id,
                    'ended_at' => $nowUtc->toIso8601String(),
                    'duration_seconds' => $durationSeconds,
                    'total_break_seconds' => $totalBreakSeconds,
                ],
                actor: $actor,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $lockedEmployee,
                $break->started_at,
                $nowUtc,
            );

            return $break->fresh();
        });
    }
}
