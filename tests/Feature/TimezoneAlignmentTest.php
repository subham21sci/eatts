<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimezoneAlignmentTest extends TestCase
{
    public function test_application_stores_utc_and_displays_asia_kolkata(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('Asia/Kolkata', config('app.display_timezone'));
    }

    public function test_mysql_session_timezone_matches_php_utc(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific session timezone verification.');
        }

        $row = DB::selectOne('SELECT @@session.time_zone AS session_tz, NOW() AS mysql_now, UTC_TIMESTAMP() AS mysql_utc');
        $phpNow = now('UTC');

        $this->assertSame('+00:00', $row->session_tz);
        $this->assertSame($row->mysql_utc, $row->mysql_now);
        $this->assertLessThanOrEqual(
            2,
            abs($phpNow->getTimestamp() - strtotime($row->mysql_now.' UTC')),
        );
    }
}
