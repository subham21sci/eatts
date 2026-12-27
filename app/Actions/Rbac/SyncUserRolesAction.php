<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Rbac\SuperAdminGuard;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class SyncUserRolesAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SuperAdminGuard $superAdminGuard,
    ) {}

    /**
     * @param  list<int>  $roleIds
     */
    public function handle(User $targetUser, array $roleIds, User $actor): User
    {
        return DB::transaction(function () use ($targetUser, $roleIds, $actor): User {
            /** @var User $lockedTarget */
            $lockedTarget = User::query()
                ->with('roles')
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            $requestedIds = array_values(array_unique(array_map('intval', $roleIds)));

            $requestedRoles = Role::query()
                ->with('permissions')
                ->where('guard_name', 'web')
                ->whereIn('id', $requestedIds)
                ->get()
                ->keyBy('id');

            if ($requestedRoles->count() !== count($requestedIds)) {
                throw new DomainException('One or more selected roles are invalid for the web guard.');
            }

            $currentRoles = $lockedTarget->roles->keyBy('id');
            $currentIds = $currentRoles->keys()->map(static fn ($id): int => (int) $id)->all();

            $toAddIds = array_values(array_diff($requestedIds, $currentIds));
            $toRemoveIds = array_values(array_diff($currentIds, $requestedIds));

            if ($toAddIds === [] && $toRemoveIds === []) {
                return $lockedTarget;
            }

            $actorIsSuperAdmin = $actor->isSuperAdmin();
            $rbacProtectedNames = PermissionName::rbacManagementValues();

            foreach ($toAddIds as $roleId) {
                /** @var Role $role */
                $role = $requestedRoles->get($roleId);

                if (! $role->isActive()) {
                    throw new DomainException("Inactive role \"{$role->displayLabel()}\" cannot be newly assigned.");
                }

                if ($role->isSuperAdmin() && ! $actorIsSuperAdmin) {
                    throw new DomainException('Only an active Super Admin can assign the Super Admin role.');
                }

                if (! $actorIsSuperAdmin) {
                    foreach ($role->permissions as $permission) {
                        if (! $permission->is_active) {
                            continue;
                        }

                        if (in_array($permission->name, $rbacProtectedNames, true)) {
                            throw new DomainException("Only an active Super Admin can assign role \"{$role->displayLabel()}\" because it grants RBAC management permissions.");
                        }

                        if (! $actor->hasPermissionTo($permission->name, 'web')) {
                            throw new DomainException("You cannot assign role \"{$role->displayLabel()}\" because it grants permission \"{$permission->name}\" which you do not hold.");
                        }
                    }
                }
            }

            foreach ($toRemoveIds as $roleId) {
                /** @var Role $role */
                $role = $currentRoles->get($roleId);

                if ($role->isSuperAdmin()) {
                    if (! $actorIsSuperAdmin) {
                        throw new DomainException('Only an active Super Admin can remove the Super Admin role.');
                    }

                    // Prevent removing the last active Super Admin (with row locking for concurrency safety).
                    $this->superAdminGuard->assertNotLastActiveSuperAdmin(
                        $lockedTarget,
                        'Cannot remove the Super Admin role from the last active Super Admin account.',
                    );
                }
            }

            $oldRoleNames = $currentRoles->pluck('name')->sort()->values()->all();

            if ($toAddIds !== []) {
                $lockedTarget->roles()->syncWithoutDetaching($toAddIds);
            }

            if ($toRemoveIds !== []) {
                $lockedTarget->roles()->detach($toRemoveIds);
            }

            $lockedTarget->unsetRelation('roles');
            $updatedRoles = $lockedTarget->roles()->orderBy('name')->get();
            $newRoleNames = $updatedRoles->pluck('name')->values()->all();

            $addedNames = $requestedRoles->only($toAddIds)->pluck('name')->sort()->values()->all();
            $removedNames = $currentRoles->only($toRemoveIds)->pluck('name')->sort()->values()->all();

            $this->auditLogger->log(
                event: 'user_access.roles_updated',
                auditable: $lockedTarget,
                oldValues: ['roles' => $oldRoleNames],
                newValues: [
                    'roles' => $newRoleNames,
                    'added' => $addedNames,
                    'removed' => $removedNames,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedTarget->setRelation('roles', $updatedRoles);
        });
    }
}
