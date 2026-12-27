<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Uses explicit table names (not Eloquent models) because migrations are
     * historical snapshots. Does not assign super_admin to any user account.
     */
    public function up(): void
    {
        $rolesTable = (string) config('permission.table_names.roles', 'roles');
        $permissionsTable = (string) config('permission.table_names.permissions', 'permissions');
        $roleHasPermissionsTable = (string) config('permission.table_names.role_has_permissions', 'role_has_permissions');
        $now = now('UTC');

        $systemRoles = [
            'admin' => [
                'display_name' => 'Admin',
                'description' => 'Full operational administrator across employees, attendance, projects, tasks, reports, and audit logs.',
            ],
            'manager' => [
                'display_name' => 'Manager',
                'description' => 'Team manager with scoped access to direct reports, assigned projects, task management, approvals, and team reports.',
            ],
            'employee' => [
                'display_name' => 'Employee',
                'description' => 'Standard employee with access to own attendance, assigned projects and tasks, time tracking, and daily work reports.',
            ],
        ];

        foreach ($systemRoles as $roleName => $meta) {
            $existing = DB::table($rolesTable)
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->first();

            if ($existing !== null) {
                DB::table($rolesTable)
                    ->where('id', $existing->id)
                    ->update([
                        'display_name' => $existing->display_name ?: $meta['display_name'],
                        'description' => $existing->description ?: $meta['description'],
                        'is_active' => true,
                        'is_system' => true,
                        'updated_at' => $now,
                    ]);
            }
        }

        // Backfill metadata on all existing permissions without changing name or guard_name.
        $existingPermissions = DB::table($permissionsTable)
            ->where('guard_name', 'web')
            ->get();

        foreach ($existingPermissions as $permission) {
            $module = Str::contains($permission->name, '.')
                ? Str::before($permission->name, '.')
                : 'general';

            $displayName = $this->deriveDisplayName((string) $permission->name);

            DB::table($permissionsTable)
                ->where('id', $permission->id)
                ->update([
                    'display_name' => $permission->display_name ?: $displayName,
                    'module' => $permission->module ?: $module,
                    'is_active' => true,
                    'is_system' => true,
                    'updated_at' => $now,
                ]);
        }

        $rbacPermissions = [
            'roles.view' => [
                'display_name' => 'View Roles',
                'description' => 'View dynamic and system roles, their permissions, and assigned user counts.',
                'module' => 'roles',
            ],
            'roles.create' => [
                'display_name' => 'Create Roles',
                'description' => 'Create new dynamic roles with initial permissions.',
                'module' => 'roles',
            ],
            'roles.edit' => [
                'display_name' => 'Edit Roles',
                'description' => 'Update role metadata and manage role permission assignments.',
                'module' => 'roles',
            ],
            'roles.deactivate' => [
                'display_name' => 'Activate / Deactivate Roles',
                'description' => 'Activate or deactivate non-protected roles without physical deletion.',
                'module' => 'roles',
            ],
            'permissions.view' => [
                'display_name' => 'View Permissions',
                'description' => 'View permissions grouped by module along with role and direct user usage.',
                'module' => 'permissions',
            ],
            'permissions.create' => [
                'display_name' => 'Create Permissions',
                'description' => 'Register new permission identifiers for backend-enforced features.',
                'module' => 'permissions',
            ],
            'permissions.edit' => [
                'display_name' => 'Edit Permissions',
                'description' => 'Update permission display names, modules, and descriptions.',
                'module' => 'permissions',
            ],
            'permissions.deactivate' => [
                'display_name' => 'Activate / Deactivate Permissions',
                'description' => 'Activate or deactivate non-protected permissions without physical deletion.',
                'module' => 'permissions',
            ],
            'user_access.view' => [
                'display_name' => 'View User Access',
                'description' => 'Inspect assigned roles, direct permissions, and effective permissions for users.',
                'module' => 'user_access',
            ],
            'user_access.manage' => [
                'display_name' => 'Manage User Access',
                'description' => 'Assign or remove user roles and grant or revoke direct permissions.',
                'module' => 'user_access',
            ],
            'access_history.view' => [
                'display_name' => 'View Access History',
                'description' => 'View append-only audit logs for role, permission, and user access changes.',
                'module' => 'access_history',
            ],
        ];

        foreach ($rbacPermissions as $name => $meta) {
            $exists = DB::table($permissionsTable)
                ->where('name', $name)
                ->where('guard_name', 'web')
                ->exists();

            if (! $exists) {
                DB::table($permissionsTable)->insert([
                    'name' => $name,
                    'guard_name' => 'web',
                    'display_name' => $meta['display_name'],
                    'description' => $meta['description'],
                    'module' => $meta['module'],
                    'is_active' => true,
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Create protected super_admin role (never assigned to any user by migration).
        $superAdmin = DB::table($rolesTable)
            ->where('name', 'super_admin')
            ->where('guard_name', 'web')
            ->first();

        if ($superAdmin === null) {
            $superAdminId = DB::table($rolesTable)->insertGetId([
                'name' => 'super_admin',
                'guard_name' => 'web',
                'display_name' => 'Super Admin',
                'description' => 'Protected system-level role with full access control and system oversight.',
                'is_active' => true,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $superAdminId = $superAdmin->id;

            DB::table($rolesTable)
                ->where('id', $superAdminId)
                ->update([
                    'display_name' => $superAdmin->display_name ?: 'Super Admin',
                    'description' => $superAdmin->description ?: 'Protected system-level role with full access control and system oversight.',
                    'is_active' => true,
                    'is_system' => true,
                    'updated_at' => $now,
                ]);
        }

        // Grant all active web permissions (existing + new RBAC) to super_admin only.
        $activePermissionIds = DB::table($permissionsTable)
            ->where('guard_name', 'web')
            ->where('is_active', true)
            ->pluck('id');

        $pivotRows = $activePermissionIds
            ->map(static fn (int|string $permissionId): array => [
                'permission_id' => $permissionId,
                'role_id' => $superAdminId,
            ])
            ->all();

        if ($pivotRows !== []) {
            DB::table($roleHasPermissionsTable)->insertOrIgnore($pivotRows);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Intentionally a no-op for safety.
     *
     * Rolling back this migration must never delete the protected super_admin
     * role, remove role assignments, or strip system permissions. Use the
     * documented controlled recovery / forward-fix procedure instead.
     */
    public function down(): void
    {
        // Intentionally preserved. See docs/SECURITY.md for recovery procedures.
    }

    private function deriveDisplayName(string $permissionName): string
    {
        if (! Str::contains($permissionName, '.')) {
            return Str::headline(str_replace('_', ' ', $permissionName));
        }

        [$module, $action] = explode('.', $permissionName, 2);

        $moduleLabel = Str::headline(str_replace('_', ' ', $module));
        $actionLabel = Str::headline(str_replace(['_', '.'], ' ', $action));

        return trim("{$moduleLabel}: {$actionLabel}");
    }
};
