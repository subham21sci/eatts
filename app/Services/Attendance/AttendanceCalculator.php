<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class AttendanceCalculator
{
    public function displayTimezone(): string
    {
        return (string) config('app.display_timezone', 'Asia/Kolkata');
    }

    /**
     * Derive the employee's work_date from a UTC clock-in timestamp in the display timezone (Asia/Kolkata).
     */
    public function workDateFor(CarbonInterface $clockedInAtUtc): string
    {
        return CarbonImmutable::instance($clockedInAtUtc)
            ->utc()
            ->setTimezone($this->displayTimezone())
            ->toDateString();
    }

    public function elapsedSeconds(CarbonInterface $startedAtUtc, CarbonInterface $endedAtUtc): int
    {
        $start = CarbonImmutable::instance($startedAtUtc)->utc()->getTimestamp();
        $end = CarbonImmutable::instance($endedAtUtc)->utc()->getTimestamp();

        return max(0, $end - $start);
    }

    public function netWorkSeconds(
        CarbonInterface $clockedInAtUtc,
        CarbonInterface $clockedOutAtUtc,
        int $totalBreakSeconds,
    ): int {
        $grossSeconds = $this->elapsedSeconds($clockedInAtUtc, $clockedOutAtUtc);

        return max(0, $grossSeconds - max(0, $totalBreakSeconds));
    }

    /**
     * Convert a datetime-local string entered in the display timezone (Asia/Kolkata) to UTC.
     */
    public function parseDisplayDateTimeToUtc(string $localDateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($localDateTime, $this->displayTimezone())->utc();
    }
}
