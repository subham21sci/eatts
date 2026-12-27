<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Models\Permission;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class TogglePermissionStatusAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function deactivate(Permission $permission, User $actor): Permission
    {
        return DB::transaction(function () use ($permission, $actor): Permission {
            /** @var Permission $lockedPermission */
            $lockedPermission = Permission::query()->whereKey($permission->id)->lockForUpdate()->firstOrFail();

            if ($lockedPermission->isProtectedSystemPermission()) {
                throw new DomainException('Protected system permissions cannot be deactivated.');
            }

            if (! $lockedPermission->isActive()) {
                throw new DomainException('Permission is already inactive.');
            }

            $rolesCount = $lockedPermission->roles()->count();
            $directUsersCount = $lockedPermission->users()->count();

            $lockedPermission->update(['is_active' => false]);

            $this->auditLogger->log(
                event: 'permission.deactivated',
                auditable: $lockedPermission,
                oldValues: ['is_active' => true],
                newValues: [
                    'is_active' => false,
                    'roles_preserved' => $rolesCount,
                    'direct_users_preserved' => $directUsersCount,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedPermission;
        });
    }

    public function activate(Permission $permission, User $actor): Permission
    {
        return DB::transaction(function () use ($permission, $actor): Permission {
            /** @var Permission $lockedPermission */
            $lockedPermission = Permission::query()->whereKey($permission->id)->lockForUpdate()->firstOrFail();

            if ($lockedPermission->isProtectedSystemPermission() && ! $actor->isSuperAdmin()) {
                throw new DomainException('Only an active Super Admin can reactivate system permissions.');
            }

            if ($lockedPermission->isActive()) {
                throw new DomainException('Permission is already active.');
            }

            $lockedPermission->update(['is_active' => true]);

            $this->auditLogger->log(
                event: 'permission.reactivated',
                auditable: $lockedPermission,
                oldValues: ['is_active' => false],
                newValues: ['is_active' => true],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedPermission;
        });
    }
}
