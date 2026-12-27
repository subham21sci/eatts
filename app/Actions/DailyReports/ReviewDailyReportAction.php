<?php

declare(strict_types=1);

namespace App\Actions\DailyReports;

use App\Enums\ApprovalStatus;
use App\Enums\DailyReportStatus;
use App\Models\Approval;
use App\Models\DailyWorkReport;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class ReviewDailyReportAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(
        DailyWorkReport $report,
        User $reviewer,
        ApprovalStatus $decision,
        ?string $note = null,
    ): DailyWorkReport {
        if (! in_array($decision, [ApprovalStatus::Approved, ApprovalStatus::ChangesRequested], true)) {
            throw new DomainException('Decision must be approved or changes requested.');
        }

        $cleanNote = $note !== null ? trim($note) : null;

        if ($decision === ApprovalStatus::ChangesRequested && ($cleanNote === null || $cleanNote === '')) {
            throw new DomainException('A review comment is required when requesting changes.');
        }

        return DB::transaction(function () use ($report, $reviewer, $decision, $cleanNote): DailyWorkReport {
            $lockedReport = DailyWorkReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($lockedReport->status !== DailyReportStatus::Submitted) {
                throw new DomainException('Only submitted reports can be reviewed.');
            }

            $reviewerEmployeeId = $reviewer->employee()->value('id');

            if ($reviewerEmployeeId !== null && $lockedReport->employee_id === $reviewerEmployeeId) {
                throw new DomainException('You cannot review your own daily work report.');
            }

            $nowUtc = now('UTC');
            $newReportStatus = $decision === ApprovalStatus::Approved
                ? DailyReportStatus::Approved
                : DailyReportStatus::ChangesRequested;

            $pendingApproval = Approval::query()
                ->where('approvable_type', $lockedReport->getMorphClass())
                ->where('approvable_id', $lockedReport->id)
                ->pending()
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($pendingApproval instanceof Approval) {
                $pendingApproval->update([
                    'decided_by' => $reviewer->id,
                    'status' => $decision,
                    'decision_note' => $cleanNote !== '' ? $cleanNote : null,
                    'decided_at' => $nowUtc,
                ]);
            } else {
                Approval::create([
                    'approvable_type' => $lockedReport->getMorphClass(),
                    'approvable_id' => $lockedReport->id,
                    'requested_by' => $lockedReport->employee->user_id,
                    'decided_by' => $reviewer->id,
                    'status' => $decision,
                    'decision_note' => $cleanNote !== '' ? $cleanNote : null,
                    'decided_at' => $nowUtc,
                ]);
            }

            $lockedReport->update([
                'status' => $newReportStatus,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $nowUtc,
            ]);

            $this->auditLogger->log(
                event: $decision === ApprovalStatus::Approved
                    ? 'daily_report.approved'
                    : 'daily_report.changes_requested',
                auditable: $lockedReport,
                oldValues: ['status' => DailyReportStatus::Submitted->value],
                newValues: [
                    'status' => $newReportStatus->value,
                    'decision_note' => $cleanNote,
                ],
                actor: $reviewer,
            );

            return $lockedReport->fresh(['approvals.decider', 'reviewer']);
        });
    }
}
