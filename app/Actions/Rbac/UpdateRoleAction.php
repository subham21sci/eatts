<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class UpdateRoleAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{display_name: string, description?: string|null}  $data
     */
    public function handle(Role $role, array $data, User $actor): Role
    {
        return DB::transaction(function () use ($role, $data, $actor): Role {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();

            if ($lockedRole->isProtectedSystemRole() && ! $actor->isSuperAdmin()) {
                throw new DomainException('Only an active Super Admin can update system roles.');
            }

            $oldValues = [
                'display_name' => $lockedRole->display_name,
                'description' => $lockedRole->description,
            ];

            $newDisplayName = trim($data['display_name']);
            $newDescription = isset($data['description']) && trim($data['description']) !== ''
                ? trim($data['description'])
                : null;

            // Technical name, guard_name, is_active, and is_system remain immutable here.
            $lockedRole->update([
                'display_name' => $newDisplayName,
                'description' => $newDescription,
            ]);

            $newValues = [
                'display_name' => $lockedRole->display_name,
                'description' => $lockedRole->description,
            ];

            if ($oldValues !== $newValues) {
                $this->auditLogger->log(
                    event: 'role.updated',
                    auditable: $lockedRole,
                    oldValues: $oldValues,
                    newValues: $newValues,
                    actor: $actor,
                );
            }

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedRole;
        });
    }
}
