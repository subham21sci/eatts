<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::firstOrCreate([
                'name' => $permission->value,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate(['name' => RoleName::Admin->value, 'guard_name' => 'web']);
        $admin->syncPermissions(PermissionName::values());

        $manager = Role::firstOrCreate(['name' => RoleName::Manager->value, 'guard_name' => 'web']);
        $manager->syncPermissions([
            PermissionName::DashboardView->value,
            PermissionName::EmployeesViewTeam->value,
            PermissionName::EmployeesViewOwn->value,
            PermissionName::DepartmentsView->value,
            PermissionName::AttendanceTrackOwn->value,
            PermissionName::AttendanceViewOwn->value,
            PermissionName::AttendanceViewTeam->value,
            PermissionName::AttendanceCorrectionsRequest->value,
            PermissionName::AttendanceCorrectionsReviewTeam->value,
            // Scoped via policies strictly to projects the manager created or is actively assigned to.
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
        ]);

        $employee = Role::firstOrCreate(['name' => RoleName::Employee->value, 'guard_name' => 'web']);
        $employee->syncPermissions([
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
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
