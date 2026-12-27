<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Enums\PermissionName;
use App\Models\Permission;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SyncUserDirectPermissionsAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Grant or revoke additive direct permissions for a user.
     * Never alters role assignments or role_has_permissions.
     *
     * @param  list<int>  $permissionIds
     */
    public function handle(User $targetUser, array $permissionIds, User $actor): User
    {
        return DB::transaction(function () use ($targetUser, $permissionIds, $actor): User {
            /** @var User $lockedTarget */
            $lockedTarget = User::query()
                ->with('permissions')
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            $requestedIds = array_values(array_unique(array_map('intval', $permissionIds)));

            $requestedPermissions = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('id', $requestedIds)
                ->get()
                ->keyBy('id');

            if ($requestedPermissions->count() !== count($requestedIds)) {
                throw new DomainException('One or more selected permissions are invalid for the web guard.');
            }

            $currentPermissions = $lockedTarget->permissions->keyBy('id');
            $currentIds = $currentPermissions->keys()->map(static fn ($id): int => (int) $id)->all();

            $toAddIds = array_values(array_diff($requestedIds, $currentIds));
            $toRemoveIds = array_values(array_diff($currentIds, $requestedIds));

            if ($toAddIds === [] && $toRemoveIds === []) {
                return $lockedTarget;
            }

            $actorIsSuperAdmin = $actor->isSuperAdmin();
            $rbacProtectedNames = PermissionName::rbacManagementValues();

            foreach ($toAddIds as $permissionId) {
                /** @var Permission $permission */
                $permission = $requestedPermissions->get($permissionId);

                if (! $permission->isActive()) {
                    throw new DomainException("Inactive permission \"{$permission->displayLabel()}\" cannot be newly granted.");
                }

                if (! $actorIsSuperAdmin) {
                    if (in_array($permission->name, $rbacProtectedNames, true)) {
                        throw new DomainException("Only an active Super Admin can grant RBAC management permission \"{$permission->name}\".");
                    }

                    if (! $actor->hasPermissionTo($permission->name, 'web')) {
                        throw new DomainException("You cannot grant permission \"{$permission->name}\" because you do not hold it.");
                    }
                }
            }

            $oldPermissionNames = $currentPermissions->pluck('name')->sort()->values()->all();

            if ($toAddIds !== []) {
                $lockedTarget->permissions()->syncWithoutDetaching($toAddIds);
            }

            if ($toRemoveIds !== []) {
                $lockedTarget->permissions()->detach($toRemoveIds);
            }

            $lockedTarget->unsetRelation('permissions');
            $updatedPermissions = $lockedTarget->permissions()->orderBy('name')->get();
            $newPermissionNames = $updatedPermissions->pluck('name')->values()->all();

            $addedNames = $requestedPermissions->only($toAddIds)->pluck('name')->sort()->values()->all();
            $removedNames = $currentPermissions->only($toRemoveIds)->pluck('name')->sort()->values()->all();

            $this->auditLogger->log(
                event: 'user_access.direct_permissions_updated',
                auditable: $lockedTarget,
                oldValues: ['direct_permissions' => $oldPermissionNames],
                newValues: [
                    'direct_permissions' => $newPermissionNames,
                    'added' => $addedNames,
                    'removed' => $removedNames,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedTarget->setRelation('permissions', $updatedPermissions);
        });
    }
}
