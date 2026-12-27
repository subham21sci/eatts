<?php

declare(strict_types=1);

namespace App\Enums;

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

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
