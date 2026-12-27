<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Enums\BreakType;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class StartBreakAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(Employee $employee, User $actor, BreakType $breakType = BreakType::General): BreakSession
    {
        try {
            return DB::transaction(function () use ($employee, $actor, $breakType): BreakSession {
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
                    throw new DomainException('You must clock in before starting a break.');
                }

                $hasActiveBreak = BreakSession::query()
                    ->where('attendance_session_id', $session->id)
                    ->active()
                    ->lockForUpdate()
                    ->exists();

                if ($hasActiveBreak) {
                    throw new DomainException('You already have an active break.');
                }

                $nowUtc = now('UTC');

                $break = BreakSession::create([
                    'attendance_session_id' => $session->id,
                    'employee_id' => $lockedEmployee->id,
                    'break_type' => $breakType,
                    'started_at' => $nowUtc,
                    'ended_at' => null,
                    'duration_seconds' => 0,
                    'active_flag' => 1,
                ]);

                $session->update([
                    'status' => AttendanceStatus::OnBreak,
                ]);

                AttendanceEvent::create([
                    'attendance_session_id' => $session->id,
                    'employee_id' => $lockedEmployee->id,
                    'event_type' => AttendanceEventType::BreakStart,
                    'source' => AttendanceEventSource::Employee,
                    'occurred_at' => $nowUtc,
                    'actor_user_id' => $actor->id,
                    'metadata' => [
                        'break_session_id' => $break->id,
                        'break_type' => $breakType->value,
                    ],
                    'created_at' => $nowUtc,
                ]);

                $this->auditLogger->log(
                    event: 'attendance.break_start',
                    auditable: $break,
                    newValues: [
                        'attendance_session_id' => $session->id,
                        'break_type' => $breakType->value,
                        'started_at' => $nowUtc->toIso8601String(),
                    ],
                    actor: $actor,
                );

                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee($lockedEmployee, $nowUtc);

                return $break;
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw new DomainException('You already have an active break.', previous: $exception);
            }

            throw $exception;
        }
    }
}
