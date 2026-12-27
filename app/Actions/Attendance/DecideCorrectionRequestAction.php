<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\ApprovalStatus;
use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\CorrectionStatus;
use App\Models\Approval;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class DecideCorrectionRequestAction
{
    public function __construct(
        private readonly AttendanceCalculator $calculator,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(
        AttendanceCorrectionRequest $correctionRequest,
        User $decider,
        ApprovalStatus $decision,
        ?string $decisionNote = null,
    ): AttendanceCorrectionRequest {
        if (! in_array($decision, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
            throw new DomainException('Decision must be either approved or rejected.');
        }

        return DB::transaction(function () use ($correctionRequest, $decider, $decision, $decisionNote): AttendanceCorrectionRequest {
            $lockedRequest = AttendanceCorrectionRequest::query()
                ->whereKey($correctionRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== CorrectionStatus::Pending) {
                throw new DomainException('This correction request has already been decided.');
            }

            $deciderEmployeeId = $decider->employee()->value('id');

            if ($deciderEmployeeId !== null && $lockedRequest->employee_id === $deciderEmployeeId) {
                throw new DomainException('You cannot review your own correction request.');
            }

            $nowUtc = now('UTC');
            $cleanNote = $decisionNote !== null ? trim($decisionNote) : null;

            $approval = Approval::query()
                ->where('approvable_type', $lockedRequest->getMorphClass())
                ->where('approvable_id', $lockedRequest->id)
                ->lockForUpdate()
                ->first();

            if ($approval instanceof Approval) {
                $approval->update([
                    'decided_by' => $decider->id,
                    'status' => $decision,
                    'decision_note' => $cleanNote !== '' ? $cleanNote : null,
                    'decided_at' => $nowUtc,
                ]);
            } else {
                Approval::create([
                    'approvable_type' => $lockedRequest->getMorphClass(),
                    'approvable_id' => $lockedRequest->id,
                    'requested_by' => $lockedRequest->employee->user_id,
                    'decided_by' => $decider->id,
                    'status' => $decision,
                    'decision_note' => $cleanNote !== '' ? $cleanNote : null,
                    'decided_at' => $nowUtc,
                ]);
            }

            if ($decision === ApprovalStatus::Rejected) {
                $lockedRequest->update(['status' => CorrectionStatus::Rejected]);

                $this->auditLogger->log(
                    event: 'attendance.correction_rejected',
                    auditable: $lockedRequest,
                    oldValues: ['status' => CorrectionStatus::Pending->value],
                    newValues: [
                        'status' => CorrectionStatus::Rejected->value,
                        'decision_note' => $cleanNote,
                    ],
                    actor: $decider,
                );

                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                    $lockedRequest->employee_id,
                    $lockedRequest->original_clock_in_at,
                    $lockedRequest->original_clock_out_at,
                );

                return $lockedRequest->fresh(['approval', 'attendanceSession']);
            }

            $session = AttendanceSession::query()
                ->whereKey($lockedRequest->attendance_session_id)
                ->lockForUpdate()
                ->firstOrFail();

            $effectiveIn = $lockedRequest->requested_clock_in_at ?? $session->clocked_in_at;
            $effectiveOut = $lockedRequest->requested_clock_out_at ?? $session->clocked_out_at;
            $effectiveWorkMode = $lockedRequest->requested_work_mode ?? $session->work_mode;

            if ($effectiveOut === null || $effectiveOut->lessThanOrEqualTo($effectiveIn)) {
                throw new DomainException('Approved clock-out time must be after clock-in time.');
            }

            $effectiveWorkDate = $this->calculator->workDateFor($effectiveIn);
            $netWorkSeconds = $this->calculator->netWorkSeconds(
                $effectiveIn,
                $effectiveOut,
                $session->total_break_seconds,
            );

            $oldSessionValues = [
                'work_date' => $session->work_date->toDateString(),
                'work_mode' => $session->work_mode->value,
                'clocked_in_at' => $session->clocked_in_at->toIso8601String(),
                'clocked_out_at' => $session->clocked_out_at?->toIso8601String(),
                'net_work_seconds' => $session->net_work_seconds,
            ];

            // Approved rule (Option A): append a new immutable correction event, never mutate original events.
            AttendanceEvent::create([
                'attendance_session_id' => $session->id,
                'employee_id' => $session->employee_id,
                'event_type' => AttendanceEventType::CorrectionApplied,
                'source' => AttendanceEventSource::Correction,
                'occurred_at' => $nowUtc,
                'actor_user_id' => $decider->id,
                'correction_request_id' => $lockedRequest->id,
                'metadata' => [
                    'original' => $oldSessionValues,
                    'applied' => [
                        'work_date' => $effectiveWorkDate,
                        'work_mode' => $effectiveWorkMode->value,
                        'clocked_in_at' => $effectiveIn->toIso8601String(),
                        'clocked_out_at' => $effectiveOut->toIso8601String(),
                        'net_work_seconds' => $netWorkSeconds,
                    ],
                    'decision_note' => $cleanNote,
                ],
                'created_at' => $nowUtc,
            ]);

            $session->update([
                'work_date' => $effectiveWorkDate,
                'work_mode' => $effectiveWorkMode,
                'clocked_in_at' => $effectiveIn,
                'clocked_out_at' => $effectiveOut,
                'net_work_seconds' => $netWorkSeconds,
            ]);

            $lockedRequest->update(['status' => CorrectionStatus::Approved]);

            $this->auditLogger->log(
                event: 'attendance.correction_approved',
                auditable: $lockedRequest,
                oldValues: $oldSessionValues,
                newValues: [
                    'work_date' => $effectiveWorkDate,
                    'work_mode' => $effectiveWorkMode->value,
                    'clocked_in_at' => $effectiveIn->toIso8601String(),
                    'clocked_out_at' => $effectiveOut->toIso8601String(),
                    'net_work_seconds' => $netWorkSeconds,
                    'decision_note' => $cleanNote,
                ],
                actor: $decider,
            );

            app(DailyWorkReportEventDispatcher::class)->refreshForEmployee(
                $session->employee_id,
                $effectiveIn,
                $effectiveOut,
            );

            return $lockedRequest->fresh(['approval', 'attendanceSession']);
        });
    }
}
