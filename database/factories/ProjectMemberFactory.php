<?php

namespace Database\Factories;

use App\Enums\ProjectMemberRole;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectMember>
 */
class ProjectMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'employee_id' => Employee::factory(),
            'project_role' => ProjectMemberRole::Member,
            'added_by' => User::factory(),
            'joined_at' => now('UTC'),
            'removed_at' => null,
            'active_flag' => 1,
        ];
    }

    public function removed(): static
    {
        return $this->state(fn (): array => [
            'removed_at' => now('UTC'),
            'active_flag' => null,
        ]);
    }
}
