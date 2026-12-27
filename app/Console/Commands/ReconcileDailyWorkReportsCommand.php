<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\DailyReports\DailyWorkReportGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('app:reconcile-daily-work-reports {--date= : Optional YYYY-MM-DD local work date} {--days=2 : Number of recent local work dates to reconcile when --date is omitted}')]
#[Description('Idempotently generate and reconcile automated daily work reports for recorded employee activity')]
class ReconcileDailyWorkReportsCommand extends Command
{
    public function handle(
        DailyWorkReportGenerator $generator,
        AttendanceCalculator $calculator,
    ): int {
        $displayTz = $calculator->displayTimezone();
        $dateOption = trim((string) $this->option('date'));

        if ($dateOption !== '') {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOption)) {
                $this->error('Invalid --date format. Expected YYYY-MM-DD.');

                return self::FAILURE;
            }
            $dates = [$dateOption];
        } else {
            $days = max(1, min(31, (int) $this->option('days')));
            $todayLocal = CarbonImmutable::now($displayTz)->startOfDay();
            $dates = [];

            for ($i = $days - 1; $i >= 0; $i--) {
                $dates[] = $todayLocal->subDays($i)->toDateString();
            }
        }

        $windowStartUtc = CarbonImmutable::parse($dates[0], $displayTz)->startOfDay()->utc();

        $processed = 0;
        $reportsPresent = 0;
        $failed = 0;

        // Consider all active employees, plus inactive employees who were deactivated during
        // or after the target reconciliation window so same-day activity is not dropped.
        Employee::query()
            ->where(function ($query) use ($windowStartUtc): void {
                $query->where('is_active', true)
                    ->orWhere('deactivated_at', '>=', $windowStartUtc);
            })
            ->orderBy('id')
            ->chunkById(100, function ($employees) use ($dates, $generator, &$processed, &$reportsPresent, &$failed): void {
                foreach ($employees as $employee) {
                    foreach ($dates as $workDate) {
                        $processed++;

                        try {
                            $report = $generator->generateFor($employee, $workDate, onlyIfActivityExists: true);
                            if ($report !== null) {
                                $reportsPresent++;
                            }
                        } catch (Throwable $exception) {
                            $failed++;

                            Log::error('Automated daily work report reconciliation failed.', [
                                'employee_id' => $employee->id,
                                'employee_code' => $employee->employee_code,
                                'work_date' => $workDate,
                                'error' => $exception->getMessage(),
                                'exception_class' => $exception::class,
                            ]);

                            $this->warn(sprintf(
                                'Failed reconciling employee %s (%d) for %s: %s',
                                $employee->employee_code,
                                $employee->id,
                                $workDate,
                                $exception->getMessage(),
                            ));
                        }
                    }
                }
            });

        $this->info(sprintf(
            'Reconciled %d employee-date pair(s) across %d date(s); %d report(s) created or present; %d failed.',
            $processed,
            count($dates),
            $reportsPresent,
            $failed,
        ));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
