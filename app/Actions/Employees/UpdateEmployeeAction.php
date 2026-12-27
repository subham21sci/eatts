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
     * Updates employee profile fields only. Role assignments are managed
     * separately via Access Control -> User Access so multi-role and
     * direct-permission configurations are never accidentally overwritten.
     *
     * @param  array{
     *     name: string,
     *     email: string,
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
            $employee->loadMissing(['user']);
            $user = $employee->user;

            $oldValues = [
                'employee_code' => $employee->employee_code,
                'name' => $user->name,
                'email' => $user->email,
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
                'department_id' => $employee->department_id,
                'manager_id' => $employee->manager_id,
                'job_title' => $employee->job_title,
                'default_work_mode' => $employee->default_work_mode->value,
                'joined_on' => $employee->joined_on?->toDateString(),
            ];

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
