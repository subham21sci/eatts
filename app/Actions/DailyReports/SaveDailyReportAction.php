<?php

declare(strict_types=1);

namespace App\Actions\DailyReports;

use App\Enums\DailyReportStatus;
use App\Models\DailyWorkReport;
use App\Models\DailyWorkReportTask;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

class SaveDailyReportAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     work_date?: string,
     *     completed_work?: string|null,
     *     work_in_progress?: string|null,
     *     pending_work?: string|null,
     *     blockers?: string|null,
     *     notes?: string|null,
     *     tasks?: list<array{task_id: int, summary?: string|null}>,
     * }  $data
     */
    public function create(Employee $employee, User $actor, array $data): DailyWorkReport
    {
        return DB::transaction(function () use ($employee, $actor, $data): DailyWorkReport {
            $exists = DailyWorkReport::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $data['work_date'])
                ->exists();

            if ($exists) {
                throw new DomainException('A daily work report already exists for this date.');
            }

            $report = DailyWorkReport::create([
                'employee_id' => $employee->id,
                'work_date' => $data['work_date'],
                'completed_work' => $this->nullableTrim($data['completed_work'] ?? null),
                'work_in_progress' => $this->nullableTrim($data['work_in_progress'] ?? null),
                'pending_work' => $this->nullableTrim($data['pending_work'] ?? null),
                'blockers' => $this->nullableTrim($data['blockers'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'status' => DailyReportStatus::Draft,
            ]);

            $this->syncTasks($report, $data['tasks'] ?? []);

            $this->auditLogger->log(
                event: 'daily_report.created',
                auditable: $report,
                newValues: [
                    'work_date' => $report->work_date->toDateString(),
                    'status' => $report->status->value,
                    'task_count' => count($data['tasks'] ?? []),
                ],
                actor: $actor,
            );

            return $report->load('reportTasks.task.project');
        });
    }

    /**
     * @param  array{
     *     completed_work?: string|null,
     *     work_in_progress?: string|null,
     *     pending_work?: string|null,
     *     blockers?: string|null,
     *     notes?: string|null,
     *     tasks?: list<array{task_id: int, summary?: string|null}>,
     * }  $data
     */
    public function update(DailyWorkReport $report, User $actor, array $data): DailyWorkReport
    {
        return DB::transaction(function () use ($report, $actor, $data): DailyWorkReport {
            $lockedReport = DailyWorkReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if (! $lockedReport->isEditable()) {
                throw new DomainException('Submitted or approved reports cannot be edited.');
            }

            $lockedReport->update([
                'completed_work' => $this->nullableTrim($data['completed_work'] ?? null),
                'work_in_progress' => $this->nullableTrim($data['work_in_progress'] ?? null),
                'pending_work' => $this->nullableTrim($data['pending_work'] ?? null),
                'blockers' => $this->nullableTrim($data['blockers'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $this->syncTasks($lockedReport, $data['tasks'] ?? []);

            $this->auditLogger->log(
                event: 'daily_report.updated',
                auditable: $lockedReport,
                newValues: [
                    'work_date' => $lockedReport->work_date->toDateString(),
                    'status' => $lockedReport->status->value,
                    'task_count' => count($data['tasks'] ?? []),
                ],
                actor: $actor,
            );

            return $lockedReport->fresh(['reportTasks.task.project']);
        });
    }

    /**
     * @param  list<array{task_id: int, summary?: string|null}>  $tasks
     */
    private function syncTasks(DailyWorkReport $report, array $tasks): void
    {
        DailyWorkReportTask::query()->where('daily_work_report_id', $report->id)->delete();

        $seen = [];

        foreach ($tasks as $item) {
            $taskId = (int) $item['task_id'];

            if (isset($seen[$taskId])) {
                continue;
            }

            $seen[$taskId] = true;

            DailyWorkReportTask::create([
                'daily_work_report_id' => $report->id,
                'task_id' => $taskId,
                'summary' => $this->nullableTrim($item['summary'] ?? null),
            ]);
        }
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
