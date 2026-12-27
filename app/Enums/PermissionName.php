<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Str;

enum PermissionName: string
{
    case DashboardView = 'dashboard.view';

    case EmployeesViewAny = 'employees.view_any';
    case EmployeesViewTeam = 'employees.view_team';
    case EmployeesViewOwn = 'employees.view_own';
    case EmployeesCreate = 'employees.create';
    case EmployeesUpdate = 'employees.update';
    case EmployeesDeactivate = 'employees.deactivate';

    case DepartmentsView = 'departments.view';
    case DepartmentsManage = 'departments.manage';

    case AttendanceTrackOwn = 'attendance.track_own';
    case AttendanceViewOwn = 'attendance.view_own';
    case AttendanceViewTeam = 'attendance.view_team';
    case AttendanceViewAny = 'attendance.view_any';
    case AttendanceCorrectionsRequest = 'attendance.corrections_request';
    case AttendanceCorrectionsReviewTeam = 'attendance.corrections_review_team';
    case AttendanceCorrectionsReviewAny = 'attendance.corrections_review_any';

    case ProjectsViewAny = 'projects.view_any';
    case ProjectsViewAssigned = 'projects.view_assigned';
    case ProjectsCreate = 'projects.create';
    case ProjectsUpdate = 'projects.update';
    case ProjectsArchive = 'projects.archive';
    case ProjectsManageMembers = 'projects.manage_members';

    case TasksViewAny = 'tasks.view_any';
    case TasksViewAssigned = 'tasks.view_assigned';
    case TasksCreate = 'tasks.create';
    case TasksUpdate = 'tasks.update';
    case TasksAssign = 'tasks.assign';
    case TasksUpdateOwnStatus = 'tasks.update_own_status';
    case TasksReopen = 'tasks.reopen';
    case TasksCancel = 'tasks.cancel';
    case TasksComment = 'tasks.comment';

    case TimeTrackingTrackOwn = 'time_tracking.track_own';
    case TimeTrackingViewOwn = 'time_tracking.view_own';
    case TimeTrackingViewTeam = 'time_tracking.view_team';
    case TimeTrackingViewAny = 'time_tracking.view_any';

    case DailyReportsManageOwn = 'daily_reports.manage_own';
    case DailyReportsReviewTeam = 'daily_reports.review_team';
    case DailyReportsReviewAny = 'daily_reports.review_any';

    case ReportsViewTeam = 'reports.view_team';
    case ReportsViewAny = 'reports.view_any';
    case ReportsExport = 'reports.export';

    case AuditLogsView = 'audit_logs.view';

    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesEdit = 'roles.edit';
    case RolesDeactivate = 'roles.deactivate';

    case PermissionsView = 'permissions.view';
    case PermissionsCreate = 'permissions.create';
    case PermissionsEdit = 'permissions.edit';
    case PermissionsDeactivate = 'permissions.deactivate';

    case UserAccessView = 'user_access.view';
    case UserAccessManage = 'user_access.manage';

    case AccessHistoryView = 'access_history.view';

    public function module(): string
    {
        return Str::before($this->value, '.');
    }

    public function displayName(): string
    {
        return match ($this) {
            self::RolesView => 'View Roles',
            self::RolesCreate => 'Create Roles',
            self::RolesEdit => 'Edit Roles',
            self::RolesDeactivate => 'Activate / Deactivate Roles',
            self::PermissionsView => 'View Permissions',
            self::PermissionsCreate => 'Create Permissions',
            self::PermissionsEdit => 'Edit Permissions',
            self::PermissionsDeactivate => 'Activate / Deactivate Permissions',
            self::UserAccessView => 'View User Access',
            self::UserAccessManage => 'Manage User Access',
            self::AccessHistoryView => 'View Access History',
            default => $this->deriveDisplayName(),
        };
    }

    public function description(): ?string
    {
        return match ($this) {
            self::RolesView => 'View dynamic and system roles, their permissions, and assigned user counts.',
            self::RolesCreate => 'Create new dynamic roles with initial permissions.',
            self::RolesEdit => 'Update role metadata and manage role permission assignments.',
            self::RolesDeactivate => 'Activate or deactivate non-protected roles without physical deletion.',
            self::PermissionsView => 'View permissions grouped by module along with role and direct user usage.',
            self::PermissionsCreate => 'Register new permission identifiers for backend-enforced features.',
            self::PermissionsEdit => 'Update permission display names, modules, and descriptions.',
            self::PermissionsDeactivate => 'Activate or deactivate non-protected permissions without physical deletion.',
            self::UserAccessView => 'Inspect assigned roles, direct permissions, and effective permissions for users.',
            self::UserAccessManage => 'Assign or remove user roles and grant or revoke direct permissions.',
            self::AccessHistoryView => 'View append-only audit logs for role, permission, and user access changes.',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Permissions granted to the standard Admin role by initial seeders.
     *
     * @return list<string>
     */
    public static function applicationValues(): array
    {
        $rbacValues = self::rbacManagementValues();

        return array_values(array_filter(
            self::values(),
            static fn (string $value): bool => ! in_array($value, $rbacValues, true),
        ));
    }

    /**
     * Permissions reserved initially for the protected Super Admin role.
     *
     * @return list<string>
     */
    public static function rbacManagementValues(): array
    {
        return [
            self::RolesView->value,
            self::RolesCreate->value,
            self::RolesEdit->value,
            self::RolesDeactivate->value,
            self::PermissionsView->value,
            self::PermissionsCreate->value,
            self::PermissionsEdit->value,
            self::PermissionsDeactivate->value,
            self::UserAccessView->value,
            self::UserAccessManage->value,
            self::AccessHistoryView->value,
        ];
    }

    private function deriveDisplayName(): string
    {
        [$module, $action] = explode('.', $this->value, 2);

        $moduleLabel = Str::headline(str_replace('_', ' ', $module));
        $actionLabel = Str::headline(str_replace(['_', '.'], ' ', $action));

        return trim("{$moduleLabel}: {$actionLabel}");
    }
}
