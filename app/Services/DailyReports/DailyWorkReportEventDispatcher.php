<?php

declare(strict_types=1);

namespace App\Services\DailyReports;

use App\Models\Employee;
use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class DailyWorkReportEventDispatcher
{
    public function __construct(
        private readonly DailyWorkReportGenerator $generator,
        private readonly AttendanceCalculator $calculator,
    ) {}

    /**
     * Schedule an idempotent daily report refresh after the current DB transaction commits.
     * Supports cross-midnight sessions by refreshing every local Asia/Kolkata date in [startUtc, endUtc].
     */
    public function refreshForEmployee(
        Employee|int $employee,
        ?CarbonInterface $startUtc = null,
        ?CarbonInterface $endUtc = null,
    ): void {
        $employeeId = $employee instanceof Employee ? $employee->id : $employee;
        $dates = $this->resolveDates($startUtc ?? now('UTC'), $endUtc);

        DB::afterCommit(function () use ($employeeId, $dates): void {
            $model = Employee::query()->find($employeeId);

            if (! $model instanceof Employee) {
                return;
            }

            foreach ($dates as $workDate) {
                $this->generator->generateFor($model, $workDate, onlyIfActivityExists: true);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function resolveDates(CarbonInterface $startUtc, ?CarbonInterface $endUtc): array
    {
        $displayTz = $this->calculator->displayTimezone();
        $startLocal = CarbonImmutable::instance($startUtc)->utc()->setTimezone($displayTz)->startOfDay();
        $endLocal = $endUtc !== null
            ? CarbonImmutable::instance($endUtc)->utc()->setTimezone($displayTz)->startOfDay()
            : $startLocal;

        if ($endLocal->lessThan($startLocal)) {
            return [$startLocal->toDateString()];
        }

        // Cap cross-midnight refresh window at 7 days to prevent runaway loops on stale timers.
        $maxEnd = $startLocal->addDays(6);
        if ($endLocal->greaterThan($maxEnd)) {
            $dates = [$startLocal->toDateString(), $endLocal->toDateString()];

            return array_values(array_unique($dates));
        }

        $dates = [];
        $cursor = $startLocal;
        while ($cursor->lessThanOrEqualTo($endLocal)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $dates;
    }
}
