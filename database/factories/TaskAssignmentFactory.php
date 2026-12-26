<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskAssignment>
 */
class TaskAssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'task_id' => Task::factory(),
            'employee_id' => Employee::factory(),
            'assigned_by' => User::factory(),
            'assigned_at' => now('UTC'),
            'unassigned_at' => null,
            'active_flag' => 1,
        ];
    }

    public function unassigned(): static
    {
        return $this->state(fn (): array => [
            'unassigned_at' => now('UTC'),
            'active_flag' => null,
        ]);
    }
}
