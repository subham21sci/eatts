<?php

declare(strict_types=1);

namespace App\Actions\Rbac;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

class CreateRoleAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, display_name: string, description?: string|null}  $data
     */
    public function handle(array $data, User $actor): Role
    {
        $technicalName = Str::lower(trim($data['name']));

        if (in_array($technicalName, Role::SYSTEM_ROLES, true)) {
            throw new DomainException("The technical role name \"{$technicalName}\" is reserved for system roles.");
        }

        return DB::transaction(function () use ($data, $technicalName, $actor): Role {
            $exists = Role::query()
                ->where('name', $technicalName)
                ->where('guard_name', 'web')
                ->exists();

            if ($exists) {
                throw new DomainException("A role with technical name \"{$technicalName}\" already exists.");
            }

            /** @var Role $role */
            $role = Role::query()->create([
                'name' => $technicalName,
                'guard_name' => 'web',
                'display_name' => trim($data['display_name']),
                'description' => isset($data['description']) && trim($data['description']) !== ''
                    ? trim($data['description'])
                    : null,
                'is_active' => true,
                'is_system' => false,
            ]);

            $this->auditLogger->log(
                event: 'role.created',
                auditable: $role,
                newValues: [
                    'name' => $role->name,
                    'display_name' => $role->display_name,
                    'description' => $role->description,
                    'guard_name' => $role->guard_name,
                    'is_active' => $role->is_active,
                    'is_system' => $role->is_system,
                ],
                actor: $actor,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return $role;
        });
    }
}
