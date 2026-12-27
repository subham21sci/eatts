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

class SubmitDailyReportAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(DailyWorkReport $report, User $actor): DailyWorkReport
    {
        return DB::transaction(function () use ($report, $actor): DailyWorkReport {
            $lockedReport = DailyWorkReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (! $lockedReport->isEditable()) {
                throw new DomainException('This daily work report has already been submitted or approved.');
            }

            $hasContent = filled($lockedReport->completed_work)
                || filled($lockedReport->work_in_progress)
                || filled($lockedReport->pending_work)
                || filled($lockedReport->blockers)
                || filled($lockedReport->notes)
                || $lockedReport->reportTasks()->exists();

            if (! $hasContent) {
                throw new DomainException('Add at least one work update or linked task before submitting.');
            }

            $previousStatus = $lockedReport->status;
            $nowUtc = now('UTC');

            $lockedReport->update([
                'status' => DailyReportStatus::Submitted,
                'submitted_at' => $nowUtc,
            ]);

            // Create a new approval cycle entry so every submission & resubmission is preserved.
            Approval::create([
                'approvable_type' => $lockedReport->getMorphClass(),
                'approvable_id' => $lockedReport->id,
                'requested_by' => $actor->id,
                'decided_by' => null,
                'status' => ApprovalStatus::Pending,
                'decision_note' => null,
                'decided_at' => null,
            ]);

            $this->auditLogger->log(
                event: $previousStatus === DailyReportStatus::ChangesRequested
                    ? 'daily_report.resubmitted'
                    : 'daily_report.submitted',
                auditable: $lockedReport,
                oldValues: ['status' => $previousStatus->value],
                newValues: [
                    'status' => DailyReportStatus::Submitted->value,
                    'submitted_at' => $nowUtc->toIso8601String(),
                ],
                actor: $actor,
            );

            return $lockedReport->fresh(['approvals.decider']);
        });
    }
}
