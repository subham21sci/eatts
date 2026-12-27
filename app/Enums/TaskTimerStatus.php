<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskTimerStatus: string
{
    case Running = 'running';
    case Paused = 'paused';
    case Stopped = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'Running',
            self::Paused => 'Paused',
            self::Stopped => 'Stopped',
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
