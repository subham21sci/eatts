<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property int $id
 * @property string $name
 * @property string|null $display_name
 * @property string|null $description
 * @property string|null $module
 * @property string $guard_name
 * @property bool $is_active
 * @property bool $is_system
 */
class Permission extends SpatiePermission
{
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

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function isProtectedSystemPermission(): bool
    {
        return (bool) $this->is_system;
    }

    public function displayLabel(): string
    {
        return $this->display_name !== null && $this->display_name !== ''
            ? $this->display_name
            : self::deriveDisplayName($this->name);
    }

    public function moduleName(): string
    {
        return $this->module !== null && $this->module !== ''
            ? $this->module
            : self::deriveModule($this->name);
    }

    public static function deriveModule(string $permissionName): string
    {
        return Str::contains($permissionName, '.')
            ? Str::before($permissionName, '.')
            : 'general';
    }

    public static function deriveDisplayName(string $permissionName): string
    {
        if (! Str::contains($permissionName, '.')) {
            return Str::headline(str_replace('_', ' ', $permissionName));
        }

        [$module, $action] = explode('.', $permissionName, 2);

        $moduleLabel = Str::headline(str_replace('_', ' ', $module));
        $actionLabel = Str::headline(str_replace(['_', '.'], ' ', $action));

        return trim("{$moduleLabel}: {$actionLabel}");
    }

    /**
     * @param  Builder<Permission>  $query
     * @return Builder<Permission>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Permission>  $query
     * @return Builder<Permission>
     */
    #[Scope]
    protected function system(Builder $query): Builder
    {
        return $query->where('is_system', true);
    }

    /**
     * @param  Builder<Permission>  $query
     * @return Builder<Permission>
     */
    #[Scope]
    protected function inModule(Builder $query, string $module): Builder
    {
        return $query->where('module', $module);
    }
}
