<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

class UserEffectiveAccessService
{
    /**
     * Compute effective active permissions with explicit source attribution
     * (inherited from specific active role(s) and/or direct user grant).
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     display_name: string,
     *     module: string,
     *     module_label: string,
     *     description: string|null,
     *     sources: list<array{type: string, label: string, role_id?: int, role_name?: string}>
     * }>
     */
    public function effectivePermissionsWithSources(User $user): array
    {
        $user->loadMissing(['roles.permissions', 'permissions']);

        /** @var array<int, array{id: int, name: string, display_name: string, module: string, module_label: string, description: string|null, sources: list<array{type: string, label: string, role_id?: int, role_name?: string}>}> $effective */
        $effective = [];

        foreach ($user->permissions as $permission) {
            if (! $permission instanceof Permission || ! $permission->isActive()) {
                continue;
            }

            $module = $permission->moduleName();
            $effective[$permission->id] = [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->displayLabel(),
                'module' => $module,
                'module_label' => Str::headline(str_replace('_', ' ', $module)),
                'description' => $permission->description,
                'sources' => [
                    ['type' => 'direct', 'label' => 'Direct grant'],
                ],
            ];
        }

        foreach ($user->roles as $role) {
            if (! $role instanceof Role || ! $role->isActive()) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                if (! $permission instanceof Permission || ! $permission->isActive()) {
                    continue;
                }

                $source = [
                    'type' => 'role',
                    'label' => "Inherited from {$role->displayLabel()}",
                    'role_id' => $role->id,
                    'role_name' => $role->name,
                ];

                if (! isset($effective[$permission->id])) {
                    $module = $permission->moduleName();
                    $effective[$permission->id] = [
                        'id' => $permission->id,
                        'name' => $permission->name,
                        'display_name' => $permission->displayLabel(),
                        'module' => $module,
                        'module_label' => Str::headline(str_replace('_', ' ', $module)),
                        'description' => $permission->description,
                        'sources' => [$source],
                    ];
                } else {
                    $effective[$permission->id]['sources'][] = $source;
                }
            }
        }

        usort($effective, static function (array $a, array $b): int {
            return [$a['module'], $a['name']] <=> [$b['module'], $b['name']];
        });

        return array_values($effective);
    }

    /**
     * @return list<array{
     *     id: int,
     *     event: string,
     *     actor: array{id: int, name: string, email: string}|null,
     *     old_values: array<string, mixed>|null,
     *     new_values: array<string, mixed>|null,
     *     created_at: string|null
     * }>
     */
    public function accessHistoryFor(User $user): array
    {
        $employeeId = $user->employee()->value('id');

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->where(function ($query) use ($user, $employeeId): void {
                $query->where(function ($sub) use ($user): void {
                    $sub->where('auditable_type', $user->getMorphClass())
                        ->where('auditable_id', $user->id)
                        ->where('event', 'like', 'user_access.%');
                });

                if ($employeeId !== null) {
                    $query->orWhere(function ($sub) use ($employeeId): void {
                        $sub->where('event', 'employee.role_changed')
                            ->where('auditable_id', $employeeId);
                    });
                }
            })
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();

        return $logs->map(static fn (AuditLog $log): array => [
            'id' => $log->id,
            'event' => $log->event,
            'actor' => $log->actor !== null ? [
                'id' => $log->actor->id,
                'name' => $log->actor->name,
                'email' => $log->actor->email,
            ] : null,
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'created_at' => $log->created_at?->toIso8601String(),
        ])->values()->all();
    }
}
