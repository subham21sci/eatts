<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceEventType: string
{
    case ClockIn = 'clock_in';
    case ClockOut = 'clock_out';
    case BreakStart = 'break_start';
    case BreakEnd = 'break_end';
    case CorrectionApplied = 'correction_applied';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
