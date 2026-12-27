<?php

declare(strict_types=1);

namespace App\Services\DailyReports;

use App\Enums\DailyReportStatus;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Services\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DailyWorkReportGenerator
{
    public function __construct(
        private readonly DailyWorkActivityCollector $collector,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Idempotently generate or refresh an employee's automated daily work report for a local work date.
     *
     * Rules:
     * - One report per employee per work_date (UNIQUE constraint + row locking).
     * - Approved reports and their snapshots are strictly preserved and never overwritten.
     * - Employee explanations, blockers, notes, correction requests, and manager remarks are always preserved.
     * - Skips bumping version or logging if the deterministic activity hash did not change.
     */
    public function generateFor(Employee $employee, string $workDate, bool $onlyIfActivityExists = false): ?DailyWorkReport
    {
        $nowUtc = now('UTC');
        $snapshot = $this->collector->collect($employee, $workDate, $nowUtc);
        $hashPayload = $snapshot;
        unset($hashPayload['generated_at']);
        $snapshotHash = hash('sha256', (string) json_encode($hashPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        try {
            return DB::transaction(function () use ($employee, $workDate, $snapshot, $snapshotHash, $nowUtc, $onlyIfActivityExists): ?DailyWorkReport {
                Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();

                $existing = DailyWorkReport::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('work_date', $workDate)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof DailyWorkReport) {
                    // Never mutate finalized/approved historical reports.
                    if ($existing->isFinalized()) {
                        return $existing;
                    }

                    // Idempotent no-op if factual activity has not changed.
                    if ($existing->snapshot_hash === $snapshotHash && $existing->source_mode === 'auto') {
                        return $existing;
                    }

                    $newVersion = $existing->generation_version + 1;
                    $existing->update([
                        'source_mode' => 'auto',
                        'generated_snapshot' => $snapshot,
                        'snapshot_hash' => $snapshotHash,
                        'generated_at' => $nowUtc,
                        'generation_version' => $newVersion,
                        'has_incomplete_timer' => (bool) ($snapshot['totals']['has_incomplete_timer'] ?? false),
                        'has_pending_correction' => (bool) ($snapshot['totals']['has_pending_correction'] ?? false),
                    ]);

                    $this->auditLogger->log(
                        event: 'daily_report.auto_refreshed',
                        auditable: $existing,
                        newValues: [
                            'work_date' => $workDate,
                            'generation_version' => $newVersion,
                            'has_incomplete_timer' => $existing->has_incomplete_timer,
                            'daily_tracked_seconds' => $snapshot['totals']['daily_tracked_seconds'] ?? 0,
                        ],
                        actor: null,
                    );

                    return $existing->fresh();
                }

                if ($onlyIfActivityExists && ! ($snapshot['has_activity'] ?? false)) {
                    return null;
                }

                $report = DailyWorkReport::query()->create([
                    'employee_id' => $employee->id,
                    'work_date' => $workDate,
                    'source_mode' => 'auto',
                    'status' => DailyReportStatus::Generated,
                    'generated_snapshot' => $snapshot,
                    'snapshot_hash' => $snapshotHash,
                    'generated_at' => $nowUtc,
                    'generation_version' => 1,
                    'has_incomplete_timer' => (bool) ($snapshot['totals']['has_incomplete_timer'] ?? false),
                    'has_pending_correction' => (bool) ($snapshot['totals']['has_pending_correction'] ?? false),
                ]);

                $this->auditLogger->log(
                    event: 'daily_report.auto_generated',
                    auditable: $report,
                    newValues: [
                        'work_date' => $workDate,
                        'generation_version' => 1,
                        'has_incomplete_timer' => $report->has_incomplete_timer,
                        'daily_tracked_seconds' => $snapshot['totals']['daily_tracked_seconds'] ?? 0,
                    ],
                    actor: null,
                );

                return $report;
            });
        } catch (QueryException $exception) {
            // Handle concurrent insert race gracefully by returning the winning row.
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return DailyWorkReport::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('work_date', $workDate)
                    ->first();
            }

            throw $exception;
        }
    }
}
