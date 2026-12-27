<?php

declare(strict_types=1);

namespace App\Http\Requests\Rbac;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Role::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge([
                'name' => Str::lower(trim($this->input('name'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(Role::SYSTEM_ROLES),
                Rule::unique('roles', 'name')->where('guard_name', 'web'),
            ],
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'The technical name must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
            'name.not_in' => 'This technical name is reserved for a protected system role.',
            'name.unique' => 'A role with this technical name already exists.',
        ];
    }
}
