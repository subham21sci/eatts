<?php

namespace Database\Factories;

use App\Enums\ApprovalStatus;
use App\Models\Approval;
use App\Models\AttendanceCorrectionRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Approval>
 */
class ApprovalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'approvable_type' => AttendanceCorrectionRequest::class,
            'approvable_id' => AttendanceCorrectionRequest::factory(),
            'requested_by' => User::factory(),
            'decided_by' => null,
            'status' => ApprovalStatus::Pending,
            'decision_note' => null,
            'decided_at' => null,
        ];
    }
}
