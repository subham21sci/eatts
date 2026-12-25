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

    case AuditLogsView = 'audit_logs.view';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
