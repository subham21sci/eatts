<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Enums\WorkMode;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateEmployeeAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{
     *     name: string,
     *     email: string,
     *     role: string,
     *     employee_code: string,
     *     department_id?: int|null,
     *     manager_id?: int|null,
     *     job_title?: string|null,
     *     default_work_mode: string,
     *     joined_on?: string|null,
     * }  $data
     */
    public function handle(Employee $employee, array $data, User $actor): Employee
    {
        return DB::transaction(function () use ($employee, $data, $actor): Employee {
            $employee->loadMissing(['user.roles']);
            $user = $employee->user;
            $previousRole = $user->getRoleNames()->first();

            $oldValues = [
                'employee_code' => $employee->employee_code,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $previousRole,
                'department_id' => $employee->department_id,
                'manager_id' => $employee->manager_id,
                'job_title' => $employee->job_title,
                'default_work_mode' => $employee->default_work_mode->value,
                'joined_on' => $employee->joined_on?->toDateString(),
            ];

            $user->update([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
            ]);

            $user->syncRoles([$data['role']]);

            $employee->update([
                'department_id' => $data['department_id'] ?? null,
                'manager_id' => $data['manager_id'] ?? null,
                'employee_code' => strtoupper($data['employee_code']),
                'job_title' => $data['job_title'] ?? null,
                'default_work_mode' => WorkMode::from($data['default_work_mode']),
                'joined_on' => $data['joined_on'] ?? null,
            ]);

            $newValues = [
                'employee_code' => $employee->employee_code,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $data['role'],
                'department_id' => $employee->department_id,
                'manager_id' => $employee->manager_id,
                'job_title' => $employee->job_title,
                'default_work_mode' => $employee->default_work_mode->value,
                'joined_on' => $employee->joined_on?->toDateString(),
            ];

            if ($previousRole !== $data['role']) {
                $this->auditLogger->log(
                    event: 'employee.role_changed',
                    auditable: $employee,
                    oldValues: ['role' => $previousRole],
                    newValues: ['role' => $data['role']],
                    actor: $actor,
                );
            }

            $this->auditLogger->log(
                event: 'employee.updated',
                auditable: $employee,
                oldValues: $oldValues,
                newValues: $newValues,
                actor: $actor,
            );

            return $employee->fresh(['user.roles', 'department', 'manager.user']);
        });
    }
}
