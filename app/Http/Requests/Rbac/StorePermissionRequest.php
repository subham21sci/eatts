<?php

declare(strict_types=1);

namespace App\Http\Requests\Rbac;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Permission::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('name'))) {
            $updates['name'] = Str::lower(trim($this->input('name')));
        }

        if (is_string($this->input('module'))) {
            $trimmed = Str::lower(trim($this->input('module')));
            $updates['module'] = $trimmed !== '' ? $trimmed : null;
        }

        if ($updates !== []) {
            $this->merge($updates);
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
                'max:120',
                'regex:/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/',
                Rule::unique('permissions', 'name')->where('guard_name', 'web'),
            ],
            'display_name' => ['required', 'string', 'max:120'],
            'module' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'The technical permission name must follow the module.action format using lowercase letters, numbers, and underscores.',
            'name.unique' => 'A permission with this technical name already exists.',
            'module.regex' => 'The module key must start with a lowercase letter and contain only lowercase letters, numbers, and underscores.',
        ];
    }
}
