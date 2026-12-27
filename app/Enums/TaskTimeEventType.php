<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskTimeEventType: string
{
    case Started = 'started';
    case Paused = 'paused';
    case Resumed = 'resumed';
    case Stopped = 'stopped';
    case Switched = 'switched';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
