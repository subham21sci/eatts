<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Enums\PermissionName;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SyncRolePermissionsAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  list<int>  $permissionIds
     */
    public function handle(Role $role, array $permissionIds, User $actor): Role
    {
        return DB::transaction(function () use ($role, $permissionIds, $actor): Role {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()
                ->with('permissions')
                ->whereKey($role->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRole->isProtectedSystemRole() && ! $actor->isSuperAdmin()) {
                throw new DomainException('Only an active Super Admin can modify permissions for system roles.');
            }

            $requestedIds = array_values(array_unique(array_map('intval', $permissionIds)));

            $requestedPermissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('id', $requestedIds)
                ->get()
                ->keyBy('id');

            if ($requestedPermissions->count() !== count($requestedIds)) {
                throw new DomainException('One or more selected permissions are invalid for the web guard.');
            }

            $currentPermissions = $lockedRole->permissions->keyBy('id');
            $currentIds = $currentPermissions->keys()->map(static fn ($id): int => (int) $id)->all();

            $toAddIds = array_values(array_diff($requestedIds, $currentIds));
            $toRemoveIds = array_values(array_diff($currentIds, $requestedIds));

            if ($lockedRole->isSuperAdmin() && $toRemoveIds !== []) {
                throw new DomainException('Permissions cannot be removed from the protected Super Admin role.');
            }

            $actorIsSuperAdmin = $actor->isSuperAdmin();
            $rbacProtectedNames = PermissionName::rbacManagementValues();

            foreach ($toAddIds as $permissionId) {
                /** @var Permission $permission */
                $permission = $requestedPermissions->get($permissionId);

                if (! $permission->isActive()) {
                    throw new DomainException("Inactive permission \"{$permission->displayLabel()}\" cannot be newly assigned.");
                }

                if (! $actorIsSuperAdmin) {
                    if (in_array($permission->name, $rbacProtectedNames, true)) {
                        throw new DomainException("Only an active Super Admin can assign RBAC management permission \"{$permission->name}\".");
                    }

                    if (! $actor->hasPermissionTo($permission->name, 'web')) {
                        throw new DomainException("You cannot assign permission \"{$permission->name}\" because you do not hold it.");
                    }
                }
            }

            if ($toAddIds === [] && $toRemoveIds === []) {
                return $lockedRole;
            }

            $oldPermissionNames = $currentPermissions->pluck('name')->sort()->values()->all();

            if ($toAddIds !== []) {
                $lockedRole->permissions()->syncWithoutDetaching($toAddIds);
            }

            if ($toRemoveIds !== []) {
                $lockedRole->permissions()->detach($toRemoveIds);
            }

            $lockedRole->unsetRelation('permissions');
            $updatedPermissions = $lockedRole->permissions()->orderBy('name')->get();
            $newPermissionNames = $updatedPermissions->pluck('name')->values()->all();

            $addedNames = $requestedPermissions
                ->only($toAddIds)
                ->pluck('name')
                ->sort()
                ->values()
                ->all();

            $removedNames = $currentPermissions
                ->only($toRemoveIds)
                ->pluck('name')
                ->sort()
                ->values()
                ->all();

            $this->auditLogger->log(
                event: 'role.permissions_updated',
                auditable: $lockedRole,
                oldValues: ['permissions' => $oldPermissionNames],
                newValues: [
                    'permissions' => $newPermissionNames,
                    'added' => $addedNames,
                    'removed' => $removedNames,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedRole->setRelation('permissions', $updatedPermissions);
        });
    }
}
