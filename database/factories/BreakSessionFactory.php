<?php

namespace Database\Factories;

use App\Enums\BreakType;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BreakSession>
 */
class BreakSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_session_id' => AttendanceSession::factory(),
            'employee_id' => fn (array $attributes) => AttendanceSession::findOrFail($attributes['attendance_session_id'])->employee_id,
            'break_type' => BreakType::General,
            'started_at' => now('UTC')->subMinutes(15),
            'ended_at' => null,
            'duration_seconds' => 0,
            'active_flag' => 1,
        ];
    }

    public function ended(): static
    {
        return $this->state(function (array $attributes): array {
            $startedAt = $attributes['started_at'] ?? now('UTC')->subMinutes(30);
            $endedAt = (clone $startedAt)->addMinutes(15);

            return [
                'ended_at' => $endedAt,
                'duration_seconds' => 900,
                'active_flag' => null,
            ];
        });
    }
}
