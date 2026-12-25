<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Enums\WorkMode;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateEmployeeAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     role: string,
     *     employee_code: string,
     *     department_id?: int|null,
     *     manager_id?: int|null,
     *     job_title?: string|null,
     *     default_work_mode: string,
     *     joined_on?: string|null,
     * }  $data
     */
    public function handle(array $data, User $actor): Employee
    {
        return DB::transaction(function () use ($data, $actor): Employee {
            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);

            $user->assignRole($data['role']);

            $employee = Employee::create([
                'user_id' => $user->id,
                'department_id' => $data['department_id'] ?? null,
                'manager_id' => $data['manager_id'] ?? null,
                'employee_code' => strtoupper($data['employee_code']),
                'job_title' => $data['job_title'] ?? null,
                'default_work_mode' => WorkMode::from($data['default_work_mode']),
                'joined_on' => $data['joined_on'] ?? null,
                'is_active' => true,
            ]);

            $this->auditLogger->log(
                event: 'employee.created',
                auditable: $employee,
                newValues: [
                    'employee_code' => $employee->employee_code,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $data['role'],
                    'department_id' => $employee->department_id,
                    'manager_id' => $employee->manager_id,
                    'job_title' => $employee->job_title,
                    'default_work_mode' => $employee->default_work_mode->value,
                    'joined_on' => $employee->joined_on?->toDateString(),
                ],
                actor: $actor,
            );

            return $employee->load(['user.roles', 'department', 'manager.user']);
        });
    }
}
