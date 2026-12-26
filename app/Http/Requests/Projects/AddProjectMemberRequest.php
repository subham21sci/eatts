<?php

declare(strict_types=1);

namespace App\Http\Requests\Projects;

use App\Enums\ProjectMemberRole;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Project|null $project */
        $project = $this->route('project');

        return $project !== null && ($this->user()?->can('manageMembers', $project) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'project_role' => ['required', 'string', Rule::in(ProjectMemberRole::values())],
        ];
    }
}
