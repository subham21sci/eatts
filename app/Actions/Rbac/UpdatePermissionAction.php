<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Models\Permission;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

class UpdatePermissionAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{display_name: string, module: string, description?: string|null}  $data
     */
    public function handle(Permission $permission, array $data, User $actor): Permission
    {
        return DB::transaction(function () use ($permission, $data, $actor): Permission {
            /** @var Permission $lockedPermission */
            $lockedPermission = Permission::query()->whereKey($permission->id)->lockForUpdate()->firstOrFail();

            if ($lockedPermission->isProtectedSystemPermission() && ! $actor->isSuperAdmin()) {
                throw new DomainException('Only an active Super Admin can update system permissions.');
            }

            $oldValues = [
                'display_name' => $lockedPermission->display_name,
                'module' => $lockedPermission->module,
                'description' => $lockedPermission->description,
            ];

            // Technical name, guard_name, is_active, and is_system remain immutable here.
            $lockedPermission->update([
                'display_name' => trim($data['display_name']),
                'module' => Str::lower(trim($data['module'])),
                'description' => isset($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null,
            ]);

            $newValues = [
                'display_name' => $lockedPermission->display_name,
                'module' => $lockedPermission->module,
                'description' => $lockedPermission->description,
            ];

            if ($oldValues !== $newValues) {
                $this->auditLogger->log(
                    event: 'permission.updated',
                    auditable: $lockedPermission,
                    oldValues: $oldValues,
                    newValues: $newValues,
                    actor: $actor,
                );
            }

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $lockedPermission;
        });
    }
}
