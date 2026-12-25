<?php

namespace Database\Factories;

use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\WorkMode;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceCorrectionRequest>
 */
class AttendanceCorrectionRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_session_id' => AttendanceSession::factory()->clockedOut(),
            'employee_id' => fn (array $attributes) => AttendanceSession::findOrFail($attributes['attendance_session_id'])->employee_id,
            'correction_type' => CorrectionType::ClockOut,
            'original_clock_in_at' => now('UTC')->subHours(9),
            'original_clock_out_at' => now('UTC')->subHour(),
            'original_work_mode' => WorkMode::Office,
            'requested_clock_in_at' => null,
            'requested_clock_out_at' => now('UTC')->subMinutes(30),
            'requested_work_mode' => null,
            'reason' => 'Forgot to clock out before leaving the office.',
            'status' => CorrectionStatus::Pending,
        ];
    }
}
