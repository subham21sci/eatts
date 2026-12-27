<?php

namespace Database\Factories;

use App\Enums\DailyReportStatus;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyWorkReport>
 */
class DailyWorkReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'work_date' => now('UTC')->timezone(config('app.display_timezone', 'Asia/Kolkata'))->toDateString(),
            'completed_work' => fake()->sentence(),
            'work_in_progress' => fake()->sentence(),
            'pending_work' => null,
            'blockers' => null,
            'notes' => null,
            'status' => DailyReportStatus::Draft,
            'submitted_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }
}
