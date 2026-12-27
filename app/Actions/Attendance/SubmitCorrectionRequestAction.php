<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\ApprovalStatus;
use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\WorkMode;
use App\Models\Approval;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class SubmitCorrectionRequestAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     correction_type: string,
     *     requested_clock_in_at?: string|null,
     *     requested_clock_out_at?: string|null,
     *     requested_work_mode?: string|null,
     *     reason: string,
     * }  $data
     */
    public function handle(
        AttendanceSession $session,
        User $actor,
        array $data,
    ): AttendanceCorrectionRequest {
        return DB::transaction(function () use ($session, $actor, $data): AttendanceCorrectionRequest {
            $lockedSession = AttendanceSession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->clocked_out_at === null) {
                throw new DomainException('Corrections can only be requested for completed attendance sessions.');
            }

            $hasPending = AttendanceCorrectionRequest::query()
                ->where('attendance_session_id', $lockedSession->id)
                ->pending()
                ->lockForUpdate()
                ->exists();

            if ($hasPending) {
                throw new DomainException('A pending correction request already exists for this attendance session.');
            }

            $type = CorrectionType::from($data['correction_type']);
            $requestedClockInUtc = ! empty($data['requested_clock_in_at'])
                ? $this->calculator->parseDisplayDateTimeToUtc($data['requested_clock_in_at'])
                : null;
            $requestedClockOutUtc = ! empty($data['requested_clock_out_at'])
                ? $this->calculator->parseDisplayDateTimeToUtc($data['requested_clock_out_at'])
                : null;
            $requestedWorkMode = ! empty($data['requested_work_mode'])
                ? WorkMode::from($data['requested_work_mode'])
                : null;

            $effectiveIn = $requestedClockInUtc ?? $lockedSession->clocked_in_at;
            $effectiveOut = $requestedClockOutUtc ?? $lockedSession->clocked_out_at;

            if ($effectiveOut->lessThanOrEqualTo($effectiveIn)) {
                throw new DomainException('Clock-out time must be after clock-in time.');
            }

            $correction = AttendanceCorrectionRequest::create([
                'attendance_session_id' => $lockedSession->id,
                'employee_id' => $lockedSession->employee_id,
                'correction_type' => $type,
                'original_clock_in_at' => $lockedSession->clocked_in_at,
                'original_clock_out_at' => $lockedSession->clocked_out_at,
                'original_work_mode' => $lockedSession->work_mode,
                'requested_clock_in_at' => $requestedClockInUtc,
                'requested_clock_out_at' => $requestedClockOutUtc,
                'requested_work_mode' => $requestedWorkMode,
                'reason' => trim($data['reason']),
                'status' => CorrectionStatus::Pending,
            ]);

            Approval::create([
                'approvable_type' => $correction->getMorphClass(),
                'approvable_id' => $correction->id,
                'requested_by' => $actor->id,
                'decided_by' => null,
                'status' => ApprovalStatus::Pending,
                'decision_note' => null,
                'decided_at' => null,
            ]);

            $this->auditLogger->log(
                event: 'attendance.correction_requested',
                auditable: $correction,
                newValues: [
                    'attendance_session_id' => $lockedSession->id,
                    'correction_type' => $type->value,
                    'requested_clock_in_at' => $requestedClockInUtc?->toIso8601String(),
                    'requested_clock_out_at' => $requestedClockOutUtc?->toIso8601String(),
                    'requested_work_mode' => $requestedWorkMode?->value,
                    'reason' => trim($data['reason']),
                ],
                actor: $actor,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $lockedSession->employee_id,
                $lockedSession->clocked_in_at,
                $lockedSession->clocked_out_at,
            );

            return $correction->fresh(['approval']);
        });
    }
}
