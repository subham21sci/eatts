<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeamAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewTeam', AttendanceSession::class);

        /** @var User $user */
        $user = $request->user();
        $canViewAny = $user->can(PermissionName::AttendanceViewAny->value);
        $viewerEmployeeId = $user->employee()->value('id');

        $employeeFilter = $request->integer('employee_id') ?: null;
        $from = (string) $request->string('from');
        $to = (string) $request->string('to');
        $status = (string) $request->string('status');

        $allowedEmployeesQuery = Employee::query()
            ->with('user:id,name')
            ->orderBy('employee_code');

        if (! $canViewAny) {
            $allowedEmployeesQuery->where(function ($builder) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId !== null) {
                    $builder->where('id', $viewerEmployeeId)
                        ->orWhere('manager_id', $viewerEmployeeId);
                } else {
                    $builder->whereRaw('1 = 0');
                }
            });
        }

        $allowedEmployees = $allowedEmployeesQuery->get(['id', 'user_id', 'employee_code']);
        $allowedEmployeeIds = $allowedEmployees->pluck('id')->all();

        $sessions = AttendanceSession::query()
            ->with([
                'employee:id,user_id,department_id,employee_code',
                'employee.user:id,name,email',
                'employee.department:id,name',
            ])
            ->withCount('breaks')
            ->when(! $canViewAny, fn ($q) => $q->whereIn('employee_id', $allowedEmployeeIds))
            ->when($employeeFilter !== null && in_array($employeeFilter, $allowedEmployeeIds, true), fn ($q) => $q->where('employee_id', $employeeFilter))
            ->when($from !== '', fn ($q) => $q->whereDate('work_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('work_date', '<=', $to))
            ->when(in_array($status, ['clocked_in', 'on_break', 'clocked_out'], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('clocked_in_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AttendanceSession $session): array => [
                'id' => $session->id,
                'employee_code' => $session->employee->employee_code,
                'employee_name' => $session->employee->user->name,
                'department' => $session->employee->department?->name,
                'work_date' => $session->work_date->toDateString(),
                'work_mode' => $session->work_mode->value,
                'status' => $session->status->value,
                'clocked_in_at' => $session->clocked_in_at->toIso8601String(),
                'clocked_out_at' => $session->clocked_out_at?->toIso8601String(),
                'total_break_seconds' => $session->total_break_seconds,
                'net_work_seconds' => $session->net_work_seconds,
                'breaks_count' => $session->breaks_count,
            ]);

        return Inertia::render('Attendance/Team', [
            'sessions' => $sessions,
            'employees' => $allowedEmployees->map(fn (Employee $employee): array => [
                'id' => $employee->id,
                'label' => "{$employee->user->name} ({$employee->employee_code})",
            ])->values()->all(),
            'filters' => [
                'employee_id' => $employeeFilter ? (string) $employeeFilter : '',
                'from' => $from,
                'to' => $to,
                'status' => $status,
            ],
        ]);
    }
}
