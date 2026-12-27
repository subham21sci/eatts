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

class CreatePermissionAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, display_name: string, module?: string|null, description?: string|null}  $data
     */
    public function handle(array $data, User $actor): Permission
    {
        $technicalName = Str::lower(trim($data['name']));
        $module = isset($data['module']) && trim($data['module']) !== ''
            ? Str::lower(trim($data['module']))
            : Permission::deriveModule($technicalName);

        return DB::transaction(function () use ($data, $technicalName, $module, $actor): Permission {
            $exists = Permission::query()
                ->where('name', $technicalName)
                ->where('guard_name', 'web')
                ->exists();

            if ($exists) {
                throw new DomainException("A permission with technical name \"{$technicalName}\" already exists.");
            }

            /** @var Permission $permission */
            $permission = Permission::query()->create([
                'name' => $technicalName,
                'guard_name' => 'web',
                'display_name' => trim($data['display_name']),
                'module' => $module,
                'description' => isset($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null,
                'is_active' => true,
                'is_system' => false,
            ]);

            $this->auditLogger->log(
                event: 'permission.created',
                auditable: $permission,
                newValues: [
                    'name' => $permission->name,
                    'display_name' => $permission->display_name,
                    'module' => $permission->module,
                    'description' => $permission->description,
                    'guard_name' => $permission->guard_name,
                    'is_active' => $permission->is_active,
                    'is_system' => $permission->is_system,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $permission;
        });
    }
}
