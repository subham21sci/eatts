<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    public function test_work_date_uses_asia_kolkata_across_utc_midnight(): void
    {
        config(['app.display_timezone' => 'Asia/Kolkata']);
        $calculator = new AttendanceCalculator;

        // 2026-12-25 18:30:00 UTC === 2026-12-26 00:00:00 IST
        $utcMidnightIst = CarbonImmutable::parse('2026-12-25 18:30:00', 'UTC');
        $oneSecondBeforeIst = CarbonImmutable::parse('2026-12-25 18:29:59', 'UTC');

        $this->assertSame('2026-12-26', $calculator->workDateFor($utcMidnightIst));
        $this->assertSame('2026-12-25', $calculator->workDateFor($oneSecondBeforeIst));
    }

    public function test_elapsed_and_net_work_seconds_exclude_breaks_and_never_go_negative(): void
    {
        $calculator = new AttendanceCalculator;

        $start = CarbonImmutable::parse('2026-12-25 04:00:00', 'UTC');
        $end = CarbonImmutable::parse('2026-12-25 12:30:00', 'UTC');

        $this->assertSame(30600, $calculator->elapsedSeconds($start, $end));
        $this->assertSame(28800, $calculator->netWorkSeconds($start, $end, 1800));
        $this->assertSame(0, $calculator->netWorkSeconds($start, $start, 600));
        $this->assertSame(0, $calculator->elapsedSeconds($end, $start));
    }

    public function test_parse_display_datetime_converts_ist_input_to_utc(): void
    {
        config(['app.display_timezone' => 'Asia/Kolkata']);
        $calculator = new AttendanceCalculator;

        $utc = $calculator->parseDisplayDateTimeToUtc('2026-12-26T00:15');

        $this->assertSame('UTC', $utc->timezoneName);
        $this->assertSame('2026-12-25 18:45:00', $utc->format('Y-m-d H:i:s'));
    }
}
