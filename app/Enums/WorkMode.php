<?php

declare(strict_types=1);

namespace App\Enums;

enum WorkMode: string
{
    case Office = 'office';
    case Remote = 'remote';

    public function label(): string
    {
        return match ($this) {
            self::Office => 'Office',
            self::Remote => 'Remote',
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
