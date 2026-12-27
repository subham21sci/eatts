<?php

declare(strict_types=1);

namespace App\Actions\DailyReports;

use App\Enums\DailyReportStatus;
use App\Models\DailyWorkReport;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class SaveEmployeeReviewAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Save employee-entered review notes ONLY.
     * System-generated facts (generated_snapshot, source_mode, generated_at) are strictly immutable here.
     *
     * @param  array{
     *     employee_explanation?: string|null,
     *     blockers?: string|null,
     *     notes?: string|null,
     *     correction_request_note?: string|null,
     * }  $data
     */
    public function handle(DailyWorkReport $report, User $actor, array $data): DailyWorkReport
    {
        return DB::transaction(function () use ($report, $actor, $data): DailyWorkReport {
            $lockedReport = DailyWorkReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (! $lockedReport->isEditable()) {
                throw new DomainException('This report cannot be edited while under review or after approval.');
            }

            $oldValues = [
                'status' => $lockedReport->status->value,
                'employee_explanation' => $lockedReport->employee_explanation,
                'blockers' => $lockedReport->blockers,
                'notes' => $lockedReport->notes,
                'correction_request_note' => $lockedReport->correction_request_note,
            ];

            $nowUtc = now('UTC');
            $nextStatus = $lockedReport->status === DailyReportStatus::Generated
                ? DailyReportStatus::UnderEmployeeReview
                : $lockedReport->status;

            $updates = [
                'status' => $nextStatus,
                'employee_explanation' => $this->nullableTrim($data['employee_explanation'] ?? null),
                'blockers' => $this->nullableTrim($data['blockers'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'correction_request_note' => $this->nullableTrim($data['correction_request_note'] ?? null),
            ];

            if ($lockedReport->review_started_at === null && $nextStatus === DailyReportStatus::UnderEmployeeReview) {
                $updates['review_started_at'] = $nowUtc;
            }

            $lockedReport->update($updates);

            $this->auditLogger->log(
                event: filled($updates['correction_request_note'])
                    ? 'daily_report.correction_requested'
                    : 'daily_report.employee_review_saved',
                auditable: $lockedReport,
                oldValues: $oldValues,
                newValues: [
                    'status' => $nextStatus->value,
                    'employee_explanation' => $updates['employee_explanation'],
                    'blockers' => $updates['blockers'],
                    'notes' => $updates['notes'],
                    'correction_request_note' => $updates['correction_request_note'],
                ],
                actor: $actor,
            );

            return $lockedReport->fresh();
        });
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
