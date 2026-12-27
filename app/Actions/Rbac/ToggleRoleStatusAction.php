<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class ToggleRoleStatusAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function deactivate(Role $role, User $actor): Role
    {
        return DB::transaction(function () use ($role, $actor): Role {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($lockedRole->isSuperAdmin()) {
                throw new DomainException('The protected Super Admin role cannot be deactivated.');
            }

            if ($lockedRole->isProtectedSystemRole()) {
                throw new DomainException('System roles cannot be deactivated.');
            }

            if (! $lockedRole->isActive()) {
                throw new DomainException('Role is already inactive.');
            }

            $assignedUsersCount = $lockedRole->users()->count();

            $lockedRole->update(['is_active' => false]);

            $this->auditLogger->log(
                event: 'role.deactivated',
                auditable: $lockedRole,
                oldValues: ['is_active' => true],
                newValues: [
                    'is_active' => false,
                    'assigned_users_preserved' => $assignedUsersCount,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedRole;
        });
    }

    public function activate(Role $role, User $actor): Role
    {
        return DB::transaction(function () use ($role, $actor): Role {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($lockedRole->isProtectedSystemRole() && ! $actor->isSuperAdmin()) {
                throw new DomainException('Only an active Super Admin can reactivate system roles.');
            }

            if ($lockedRole->isActive()) {
                throw new DomainException('Role is already active.');
            }

            $lockedRole->update(['is_active' => true]);

            $this->auditLogger->log(
                event: 'role.reactivated',
                auditable: $lockedRole,
                oldValues: ['is_active' => false],
                newValues: ['is_active' => true],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedRole;
        });
    }
}
