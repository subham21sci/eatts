<?php

namespace Database\Factories;

use App\Enums\WorkMode;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'department_id' => Department::factory(),
            'manager_id' => null,
            'employee_code' => strtoupper(fake()->unique()->bothify('EMP-####')),
            'job_title' => fake()->jobTitle(),
            'default_work_mode' => WorkMode::Office,
            'joined_on' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'is_active' => true,
            'deactivated_at' => null,
        ];
    }

    public function remote(): static
    {
        return $this->state(fn (array $attributes) => [
            'default_work_mode' => WorkMode::Remote,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'deactivated_at' => now('UTC'),
        ]);
    }
}
