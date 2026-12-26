<?php

declare(strict_types=1);

namespace App\Enums;

enum TaskCommentType: string
{
    case Comment = 'comment';
    case ProgressUpdate = 'progress_update';
    case Blocker = 'blocker';

    public function label(): string
    {
        return match ($this) {
            self::Comment => 'Comment',
            self::ProgressUpdate => 'Progress Update',
            self::Blocker => 'Blocker',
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
