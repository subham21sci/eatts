<?php

declare(strict_types=1);

namespace App\Enums;

enum BreakType: string
{
    case General = 'general';
    case Lunch = 'lunch';
    case Short = 'short';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General',
            self::Lunch => 'Lunch',
            self::Short => 'Short Break',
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
