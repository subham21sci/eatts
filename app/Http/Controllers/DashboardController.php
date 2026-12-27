<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['employee.department:id,name,code', 'employee.manager.user:id,name', 'roles:id,name,display_name,is_active']);

        $metrics = [];

        if ($user->can(PermissionName::EmployeesViewAny->value)) {
            $metrics[] = [
                'label' => 'Active Employees',
                'value' => Employee::active()->count(),
                'hint' => 'Inactive accounts excluded',
            ];
            $metrics[] = [
                'label' => 'Departments',
                'value' => Department::active()->count(),
                'hint' => 'Active organizational units',
            ];
        }

        if ($user->can(PermissionName::EmployeesViewTeam->value) && ! $user->can(PermissionName::EmployeesViewAny->value)) {
            $teamCount = $user->employee !== null
                ? Employee::active()->where('manager_id', $user->employee->id)->count()
                : 0;

            $metrics[] = [
                'label' => 'Direct Reports',
                'value' => $teamCount,
                'hint' => 'Active team members',
            ];
        }

        if ($user->can(PermissionName::AuditLogsView->value)) {
            $metrics[] = [
                'label' => 'Audit Events',
                'value' => AuditLog::count(),
                'hint' => 'Append-only records',
            ];
        }

        return Inertia::render('Dashboard/Index', [
            'metrics' => $metrics,
            'profile' => $user->employee !== null ? [
                'id' => $user->employee->id,
                'employee_code' => $user->employee->employee_code,
                'job_title' => $user->employee->job_title,
                'default_work_mode' => $user->employee->default_work_mode->value,
                'department_name' => $user->employee->department?->name,
                'manager_name' => $user->employee->manager?->user?->name,
                'joined_on' => $user->employee->joined_on?->toDateString(),
            ] : null,
            'serverUtcNow' => now('UTC')->toIso8601String(),
        ]);
    }
}
