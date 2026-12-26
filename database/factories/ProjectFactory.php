<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PRJ-####')),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'client_name' => fake()->company(),
            'status' => ProjectStatus::Active,
            'starts_on' => now('UTC')->subWeek()->toDateString(),
            'due_on' => now('UTC')->addMonth()->toDateString(),
            'created_by' => User::factory(),
            'archived_at' => null,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (): array => [
            'status' => ProjectStatus::Archived,
            'archived_at' => now('UTC'),
        ]);
    }
}
