<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Enums\WorkMode;
use App\Models\AttendanceSession;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceSession>
 */
class AttendanceSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $clockedInAt = now('UTC')->subHours(2);

        return [
            'employee_id' => Employee::factory(),
            'work_date' => $clockedInAt->copy()->timezone(config('app.display_timezone', 'Asia/Kolkata'))->toDateString(),
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => $clockedInAt,
            'clocked_out_at' => null,
            'total_break_seconds' => 0,
            'net_work_seconds' => 0,
            'active_flag' => 1,
        ];
    }

    public function clockedOut(): static
    {
        return $this->state(function (array $attributes): array {
            $clockedInAt = $attributes['clocked_in_at'] ?? now('UTC')->subHours(8);
            $clockedOutAt = (clone $clockedInAt)->addHours(8);

            return [
                'status' => AttendanceStatus::ClockedOut,
                'clocked_out_at' => $clockedOutAt,
                'net_work_seconds' => 8 * 3600,
                'active_flag' => null,
            ];
        });
    }

    public function onBreak(): static
    {
        return $this->state(fn (): array => [
            'status' => AttendanceStatus::OnBreak,
            'active_flag' => 1,
        ]);
    }
}
