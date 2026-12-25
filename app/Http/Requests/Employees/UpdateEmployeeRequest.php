<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Enums\RoleName;
use App\Enums\WorkMode;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Employee|null $employee */
        $employee = $this->route('employee');

        return $employee !== null && ($this->user()?->can('update', $employee) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($employee->user_id),
            ],
            'role' => ['required', 'string', Rule::in(RoleName::values())],
            'employee_code' => [
                'required',
                'string',
                'max:40',
                'alpha_dash',
                Rule::unique('employees', 'employee_code')->ignore($employee->id),
            ],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'manager_id' => [
                'nullable',
                'integer',
                Rule::exists('employees', 'id'),
                Rule::notIn([$employee->id]),
            ],
            'job_title' => ['nullable', 'string', 'max:120'],
            'default_work_mode' => ['required', 'string', Rule::in(WorkMode::values())],
            'joined_on' => ['nullable', 'date'],
        ];
    }
}
