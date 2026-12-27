<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employees;

use App\Actions\Employees\CreateEmployeeAction;
use App\Actions\Employees\UpdateEmployeeAction;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\WorkMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Employee::class);

        /** @var User $user */
        $user = $request->user();

        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status');
        $workMode = (string) $request->string('work_mode');

        $query = Employee::query()
            ->with([
                'user:id,name,email,is_active',
                'user.roles:id,name,display_name,is_active',
                'department:id,name,code',
                'manager:id,user_id,employee_code',
                'manager.user:id,name',
            ])
            ->orderBy('employee_code');

        if (! $user->can(PermissionName::EmployeesViewAny->value)) {
            $managerEmployeeId = $user->employee()->value('id');
            $query->where(function ($builder) use ($user, $managerEmployeeId): void {
                $builder->where('user_id', $user->id);

                if ($managerEmployeeId !== null) {
                    $builder->orWhere('manager_id', $managerEmployeeId);
                }
            });
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('employee_code', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search): void {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if (in_array($workMode, WorkMode::values(), true)) {
            $query->where('default_work_mode', $workMode);
        }

        $employees = $query->paginate(15)->withQueryString()->through(fn (Employee $employee): array => [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->user->name,
            'email' => $employee->user->email,
            'role' => $employee->user->getRoleNames()->first(),
            'job_title' => $employee->job_title,
            'department' => $employee->department?->name,
            'manager' => $employee->manager?->user?->name,
            'default_work_mode' => $employee->default_work_mode->value,
            'joined_on' => $employee->joined_on?->toDateString(),
            'is_active' => $employee->is_active,
        ]);

        return Inertia::render('Employees/Index', [
            'employees' => $employees,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'work_mode' => $workMode,
            ],
            'canCreate' => $user->can('create', Employee::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Employee::class);

        return Inertia::render('Employees/Create', $this->formOptions());
    }

    public function store(StoreEmployeeRequest $request, CreateEmployeeAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $employee = $action->handle($request->validated(), $actor);

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Employee {$employee->employee_code} created successfully.");
    }

    public function show(Request $request, Employee $employee): Response
    {
        Gate::authorize('view', $employee);

        $employee->load([
            'user:id,name,email,is_active,deactivated_at,created_at',
            'user.roles:id,name,display_name,is_active',
            'department:id,name,code',
            'manager:id,user_id,employee_code',
            'manager.user:id,name',
            'directReports:id,user_id,manager_id,employee_code,job_title,is_active',
            'directReports.user:id,name,email',
        ]);

        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('Employees/Show', [
            'employee' => [
                'id' => $employee->id,
                'user_id' => $employee->user_id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->user->name,
                'email' => $employee->user->email,
                'role' => $employee->user->getRoleNames()->first(),
                'roles' => $employee->user->roles->map(static fn ($role): array => [
                    'name' => $role->name,
                    'display_name' => $role->displayLabel(),
                    'is_active' => $role->isActive(),
                ])->values()->all(),
                'job_title' => $employee->job_title,
                'default_work_mode' => $employee->default_work_mode->value,
                'joined_on' => $employee->joined_on?->toDateString(),
                'is_active' => $employee->is_active,
                'deactivated_at' => $employee->deactivated_at?->toIso8601String(),
                'department' => $employee->department?->only(['id', 'name', 'code']),
                'manager' => $employee->manager !== null ? [
                    'id' => $employee->manager->id,
                    'employee_code' => $employee->manager->employee_code,
                    'name' => $employee->manager->user->name,
                ] : null,
                'direct_reports' => $employee->directReports->map(fn (Employee $report): array => [
                    'id' => $report->id,
                    'employee_code' => $report->employee_code,
                    'name' => $report->user->name,
                    'email' => $report->user->email,
                    'job_title' => $report->job_title,
                    'is_active' => $report->is_active,
                ])->values()->all(),
            ],
            'canUpdate' => $viewer->can('update', $employee),
            'canDeactivate' => $viewer->can('deactivate', $employee),
            'canManageAccess' => $viewer->can(PermissionName::UserAccessView->value),
        ]);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        Gate::authorize('update', $employee);

        $employee->load(['user:id,name,email', 'user.roles:id,name,display_name,is_active']);

        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('Employees/Edit', [
            'employee' => [
                'id' => $employee->id,
                'user_id' => $employee->user_id,
                'name' => $employee->user->name,
                'email' => $employee->user->email,
                'roles' => $employee->user->roles->map(static fn ($role): array => [
                    'name' => $role->name,
                    'display_name' => $role->displayLabel(),
                    'is_active' => $role->isActive(),
                ])->values()->all(),
                'employee_code' => $employee->employee_code,
                'department_id' => $employee->department_id,
                'manager_id' => $employee->manager_id,
                'job_title' => $employee->job_title ?? '',
                'default_work_mode' => $employee->default_work_mode->value,
                'joined_on' => $employee->joined_on?->toDateString() ?? '',
                'is_active' => $employee->is_active,
            ],
            'canManageAccess' => $viewer->can(PermissionName::UserAccessView->value),
            ...$this->formOptions($employee->id),
        ]);
    }

    public function update(
        UpdateEmployeeRequest $request,
        Employee $employee,
        UpdateEmployeeAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $action->handle($employee, $request->validated(), $actor);

        return redirect()
            ->route('employees.show', $employee)
            ->with('success', "Employee {$employee->employee_code} updated successfully.");
    }

    /**
     * @return array{
     *     departments: list<array{id: int, name: string, code: string}>,
     *     managers: list<array{id: int, label: string}>,
     *     roles: list<array{value: string, label: string}>,
     *     workModes: list<array{value: string, label: string}>,
     * }
     */
    private function formOptions(?int $excludeEmployeeId = null): array
    {
        $departments = Department::active()
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Department $department): array => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])
            ->values()
            ->all();

        $managers = Employee::active()
            ->with('user:id,name')
            ->when($excludeEmployeeId !== null, fn ($query) => $query->whereKeyNot($excludeEmployeeId))
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'employee_code'])
            ->map(fn (Employee $emp): array => [
                'id' => $emp->id,
                'label' => "{$emp->user->name} ({$emp->employee_code})",
            ])
            ->values()
            ->all();

        $roles = array_map(
            fn (RoleName $role): array => ['value' => $role->value, 'label' => $role->label()],
            RoleName::cases(),
        );

        $workModes = array_map(
            fn (WorkMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
            WorkMode::cases(),
        );

        return [
            'departments' => $departments,
            'managers' => $managers,
            'roles' => $roles,
            'workModes' => $workModes,
        ];
    }
}
