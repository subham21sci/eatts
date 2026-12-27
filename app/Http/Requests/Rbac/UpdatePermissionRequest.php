<?php

declare(strict_types=1);

namespace App\Http\Requests\Rbac;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdatePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Permission|null $permission */
        $permission = $this->route('permission');

        return $permission !== null && ($this->user()?->can('update', $permission) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('module'))) {
            $this->merge([
                'module' => Str::lower(trim($this->input('module'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:120'],
            'module' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Permission|null $permission */
                $permission = $this->route('permission');

                if ($permission === null) {
                    return;
                }

                if ($this->has('name') && (string) $this->input('name') !== $permission->name) {
                    $validator->errors()->add('name', 'The technical permission name is immutable and cannot be changed.');
                }

                if ($this->has('guard_name') && (string) $this->input('guard_name') !== $permission->guard_name) {
                    $validator->errors()->add('guard_name', 'The permission guard name is immutable and cannot be changed.');
                }
            },
        ];
    }
}
