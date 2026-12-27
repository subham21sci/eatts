<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permissionEnum) {
            $permission = Permission::query()
                ->where('name', $permissionEnum->value)
                ->where('guard_name', 'web')
                ->first();

            if ($permission === null) {
                Permission::query()->create([
                    'name' => $permissionEnum->value,
                    'guard_name' => 'web',
                    'display_name' => $permissionEnum->displayName(),
                    'description' => $permissionEnum->description(),
                    'module' => $permissionEnum->module(),
                    'is_active' => true,
                    'is_system' => true,
                ]);

                continue;
            }

            // Backfill missing metadata only; never overwrite customized values or is_active.
            $updates = [];

            if ($permission->display_name === null || $permission->display_name === '') {
                $updates['display_name'] = $permissionEnum->displayName();
            }

            if (($permission->description === null || $permission->description === '') && $permissionEnum->description() !== null) {
                $updates['description'] = $permissionEnum->description();
            }

            if ($permission->module === null || $permission->module === '') {
                $updates['module'] = $permissionEnum->module();
            }

            if (! $permission->is_system) {
                $updates['is_system'] = true;
            }

            if ($updates !== []) {
                $permission->update($updates);
            }
        }

        // Protected Super Admin role: additive attachment of system permissions only.
        $superAdmin = $this->ensureSystemRole(
            name: Role::SUPER_ADMIN,
            displayName: 'Super Admin',
            description: 'Protected system-level role with full access control and system oversight.',
        );

        $existingSuperAdminPermissionIds = $superAdmin->permissions()->pluck('id')->all();
        $missingSystemPermissionIds = Permission::query()
            ->where('guard_name', 'web')
            ->where('is_system', true)
            ->where('is_active', true)
            ->whereNotIn('id', $existingSuperAdminPermissionIds)
            ->pluck('id')
            ->all();

        if ($missingSystemPermissionIds !== []) {
            $superAdmin->permissions()->syncWithoutDetaching($missingSystemPermissionIds);
        }

        // Existing predefined roles: seed default permissions ONLY when first created.
        $this->ensureSystemRoleWithInitialPermissions(
            name: RoleName::Admin->value,
            displayName: 'Admin',
            description: 'Full operational administrator across employees, attendance, projects, tasks, reports, and audit logs.',
            initialPermissions: PermissionName::applicationValues(),
        );

        $this->ensureSystemRoleWithInitialPermissions(
            name: RoleName::Manager->value,
            displayName: 'Manager',
            description: 'Team manager with scoped access to direct reports, assigned projects, task management, approvals, and team reports.',
            initialPermissions: [
                PermissionName::DashboardView->value,
                PermissionName::EmployeesViewTeam->value,
                PermissionName::EmployeesViewOwn->value,
                PermissionName::DepartmentsView->value,
                PermissionName::AttendanceTrackOwn->value,
                PermissionName::AttendanceViewOwn->value,
                PermissionName::AttendanceViewTeam->value,
                PermissionName::AttendanceCorrectionsRequest->value,
                PermissionName::AttendanceCorrectionsReviewTeam->value,
                PermissionName::ProjectsViewAssigned->value,
                PermissionName::ProjectsCreate->value,
                PermissionName::ProjectsUpdate->value,
                PermissionName::ProjectsArchive->value,
                PermissionName::ProjectsManageMembers->value,
                PermissionName::TasksViewAssigned->value,
                PermissionName::TasksCreate->value,
                PermissionName::TasksUpdate->value,
                PermissionName::TasksAssign->value,
                PermissionName::TasksUpdateOwnStatus->value,
                PermissionName::TasksReopen->value,
                PermissionName::TasksCancel->value,
                PermissionName::TasksComment->value,
                PermissionName::TimeTrackingTrackOwn->value,
                PermissionName::TimeTrackingViewOwn->value,
                PermissionName::TimeTrackingViewTeam->value,
                PermissionName::DailyReportsManageOwn->value,
                PermissionName::DailyReportsReviewTeam->value,
                PermissionName::ReportsViewTeam->value,
                PermissionName::ReportsExport->value,
            ],
        );

        $this->ensureSystemRoleWithInitialPermissions(
            name: RoleName::Employee->value,
            displayName: 'Employee',
            description: 'Standard employee with access to own attendance, assigned projects and tasks, time tracking, and daily work reports.',
            initialPermissions: [
                PermissionName::DashboardView->value,
                PermissionName::EmployeesViewOwn->value,
                PermissionName::DepartmentsView->value,
                PermissionName::AttendanceTrackOwn->value,
                PermissionName::AttendanceViewOwn->value,
                PermissionName::AttendanceCorrectionsRequest->value,
                PermissionName::ProjectsViewAssigned->value,
                PermissionName::TasksViewAssigned->value,
                PermissionName::TasksUpdateOwnStatus->value,
                PermissionName::TasksComment->value,
                PermissionName::TimeTrackingTrackOwn->value,
                PermissionName::TimeTrackingViewOwn->value,
                PermissionName::DailyReportsManageOwn->value,
            ],
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $initialPermissions
     */
    private function ensureSystemRoleWithInitialPermissions(
        string $name,
        string $displayName,
        string $description,
        array $initialPermissions,
    ): Role {
        $existing = Role::query()
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->first();

        $role = $this->ensureSystemRole($name, $displayName, $description);

        if ($existing === null) {
            $role->givePermissionTo($initialPermissions);
        }

        return $role;
    }

    private function ensureSystemRole(string $name, string $displayName, string $description): Role
    {
        $role = Role::query()
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->first();

        if ($role === null) {
            return Role::query()->create([
                'name' => $name,
                'guard_name' => 'web',
                'display_name' => $displayName,
                'description' => $description,
                'is_active' => true,
                'is_system' => true,
            ]);
        }

        // Backfill missing metadata only; never overwrite customized display_name, description, or is_active.
        $updates = [];

        if ($role->display_name === null || $role->display_name === '') {
            $updates['display_name'] = $displayName;
        }

        if ($role->description === null || $role->description === '') {
            $updates['description'] = $description;
        }

        if (! $role->is_system) {
            $updates['is_system'] = true;
        }

        if ($updates !== []) {
            $role->update($updates);
        }

        return $role;
    }
}
