<?php

namespace Database\Factories;

use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskTimeSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskTimeSession>
 */
class TaskTimeSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = now('UTC')->subMinutes(30);

        return [
            'employee_id' => Employee::factory(),
            'task_id' => Task::factory(),
            'work_date' => $startedAt->copy()->timezone(config('app.display_timezone', 'Asia/Kolkata'))->toDateString(),
            'status' => TaskTimerStatus::Running,
            'started_at' => $startedAt,
            'ended_at' => null,
            'accumulated_seconds' => 0,
            'current_segment_started_at' => $startedAt,
            'total_duration_seconds' => 0,
            'active_flag' => 1,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'status' => TaskTimerStatus::Paused,
            'accumulated_seconds' => 900,
            'current_segment_started_at' => null,
            'active_flag' => 1,
        ]);
    }

    public function stopped(): static
    {
        return $this->state(function (array $attributes): array {
            $startedAt = $attributes['started_at'] ?? now('UTC')->subHour();
            $endedAt = (clone $startedAt)->addMinutes(45);

            return [
                'status' => TaskTimerStatus::Stopped,
                'ended_at' => $endedAt,
                'accumulated_seconds' => 2700,
                'current_segment_started_at' => null,
                'total_duration_seconds' => 2700,
                'active_flag' => null,
            ];
        });
    }
}
