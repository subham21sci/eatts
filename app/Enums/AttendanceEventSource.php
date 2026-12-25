<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceEventSource: string
{
    case Employee = 'employee';
    case System = 'system';
    case Correction = 'correction';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
