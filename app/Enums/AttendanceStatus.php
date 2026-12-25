<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceStatus: string
{
    case ClockedIn = 'clocked_in';
    case OnBreak = 'on_break';
    case ClockedOut = 'clocked_out';

    public function label(): string
    {
        return match ($this) {
            self::ClockedIn => 'Clocked In',
            self::OnBreak => 'On Break',
            self::ClockedOut => 'Clocked Out',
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
