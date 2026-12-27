<?php

declare(strict_types=1);

namespace App\Http\Requests\Rbac;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Role|null $role */
        $role = $this->route('role');

        return $role !== null && ($this->user()?->can('update', $role) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Role|null $role */
                $role = $this->route('role');

                if ($role === null) {
                    return;
                }

                if ($this->has('name') && (string) $this->input('name') !== $role->name) {
                    $validator->errors()->add('name', 'The technical role name is immutable and cannot be changed.');
                }

                if ($this->has('guard_name') && (string) $this->input('guard_name') !== $role->guard_name) {
                    $validator->errors()->add('guard_name', 'The role guard name is immutable and cannot be changed.');
                }
            },
        ];
    }
}
