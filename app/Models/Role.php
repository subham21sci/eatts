<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 * @property string $guard_name
 * @property bool $is_active
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    public const string SUPER_ADMIN = 'super_admin';

    /**
     * Predefined system roles that must not be deleted or renamed.
     *
     * @var list<string>
     */
    public const array SYSTEM_ROLES = [
        self::SUPER_ADMIN,
        'admin',
        'manager',
        'employee',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === self::SUPER_ADMIN;
    }

    public function isProtectedSystemRole(): bool
    {
        return $this->is_system || $this->isSuperAdmin();
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function displayLabel(): string
    {
        return $this->display_name !== null && $this->display_name !== ''
            ? $this->display_name
            : ucwords(str_replace(['_', '-'], ' ', $this->name));
    }

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Role>  $query
     * @return Builder<Role>
     */
    #[Scope]
    protected function system(Builder $query): Builder
    {
        return $query->where('is_system', true);
    }
}
