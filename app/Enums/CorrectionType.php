<?php

declare(strict_types=1);

namespace App\Enums;

enum CorrectionType: string
{
    case ClockIn = 'clock_in';
    case ClockOut = 'clock_out';
    case WorkMode = 'work_mode';
    case FullSession = 'full_session';

    public function label(): string
    {
        return match ($this) {
            self::ClockIn => 'Clock-In Time',
            self::ClockOut => 'Clock-Out Time',
            self::WorkMode => 'Work Mode',
            self::FullSession => 'Full Session',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
