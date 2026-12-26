<?php

declare(strict_types=1);

namespace App\Enums;

enum ProjectMemberRole: string
{
    case Lead = 'lead';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'Project Lead',
            self::Member => 'Member',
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
