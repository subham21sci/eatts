<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\RoleName;
use App\Enums\WorkMode;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_can_submit_correction_request_with_ist_to_utc_conversion(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);
        $session = $this->makeCompletedSessionWithEvents($employeeUser);

        $this->actingAs($employeeUser)
            ->post("/attendance/{$session->id}/corrections", [
                'correction_type' => CorrectionType::ClockOut->value,
                // 2026-12-25 19:00 IST === 2026-12-25 13:30 UTC
                'requested_clock_out_at' => '2026-12-25T19:00',
                'reason' => 'Forgot to clock out immediately after standup.',
            ])
            ->assertRedirect(route('attendance.show', $session))
            ->assertSessionHas('success');

        $correction = AttendanceCorrectionRequest::firstOrFail();
        $this->assertSame(CorrectionStatus::Pending, $correction->status);
        $this->assertSame('2026-12-25 13:30:00', $correction->requested_clock_out_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25 12:00:00', $correction->original_clock_out_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('approvals', [
            'approvable_id' => $correction->id,
            'status' => ApprovalStatus::Pending->value,
            'requested_by' => $employeeUser->id,
        ]);
    }

    public function test_correction_request_requires_reason(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);
        $session = $this->makeCompletedSessionWithEvents($employeeUser);

        $this->actingAs($employeeUser)
            ->post("/attendance/{$session->id}/corrections", [
                'correction_type' => CorrectionType::ClockOut->value,
                'requested_clock_out_at' => '2026-12-25T19:00',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');
    }

    public function test_manager_approval_preserves_original_events_and_updates_effective_session(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $session = $this->makeCompletedSessionWithEvents($employeeUser);

        $originalClockOutEvent = AttendanceEvent::where('attendance_session_id', $session->id)
            ->where('event_type', AttendanceEventType::ClockOut->value)
            ->firstOrFail();

        $this->actingAs($employeeUser)->post("/attendance/{$session->id}/corrections", [
            'correction_type' => CorrectionType::ClockOut->value,
            // 2026-12-25 18:30 IST === 2026-12-25 13:00 UTC (+1 hour vs original 12:00 UTC)
            'requested_clock_out_at' => '2026-12-25T18:30',
            'reason' => 'Missed clock-out due to network outage.',
        ]);

        $correction = AttendanceCorrectionRequest::firstOrFail();

        $this->actingAs($manager)
            ->post("/attendance/corrections/{$correction->id}/decide", [
                'decision' => ApprovalStatus::Approved->value,
                'decision_note' => 'Verified on team chat.',
            ])
            ->assertSessionHas('success');

        $correction->refresh();
        $session->refresh();
        $originalClockOutEvent->refresh();

        $this->assertSame(CorrectionStatus::Approved, $correction->status);
        $this->assertSame(ApprovalStatus::Approved, $correction->approval->status);
        $this->assertSame($manager->id, $correction->approval->decided_by);

        // Option A: Original event untouched; new correction_applied event appended.
        $this->assertSame('2026-12-25 12:00:00', $originalClockOutEvent->occurred_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('attendance_events', [
            'attendance_session_id' => $session->id,
            'event_type' => AttendanceEventType::CorrectionApplied->value,
            'source' => AttendanceEventSource::Correction->value,
            'correction_request_id' => $correction->id,
        ]);

        // Effective session summary updated (04:00 -> 13:00 UTC = 9h = 32400s minus 1800s break = 30600s).
        $this->assertSame('2026-12-25 13:00:00', $session->clocked_out_at?->format('Y-m-d H:i:s'));
        $this->assertSame(30600, $session->net_work_seconds);
        $this->assertSame('2026-12-25 12:00:00', $correction->original_clock_out_at?->format('Y-m-d H:i:s'));
    }

    public function test_rejection_leaves_session_and_events_unchanged(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);
        $session = $this->makeCompletedSessionWithEvents($employeeUser);

        $this->actingAs($employeeUser)->post("/attendance/{$session->id}/corrections", [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => '2026-12-25T20:00',
            'reason' => 'Claimed late exit.',
        ]);

        $correction = AttendanceCorrectionRequest::firstOrFail();

        $this->actingAs($admin)
            ->post("/attendance/corrections/{$correction->id}/decide", [
                'decision' => ApprovalStatus::Rejected->value,
                'decision_note' => 'No supporting log.',
            ])
            ->assertSessionHas('success');

        $session->refresh();
        $this->assertSame(CorrectionStatus::Rejected, $correction->fresh()->status);
        $this->assertSame('2026-12-25 12:00:00', $session->clocked_out_at?->format('Y-m-d H:i:s'));
        $this->assertSame(0, AttendanceEvent::where('event_type', AttendanceEventType::CorrectionApplied->value)->count());
    }

    public function test_authorization_blocks_self_approval_and_other_team_reviews(): void
    {
        $managerA = $this->makeUserWithEmployee(RoleName::Manager);
        $managerB = $this->makeUserWithEmployee(RoleName::Manager);
        $reportOfA = $this->makeUserWithEmployee(RoleName::Employee, $managerA->employee);
        $admin = $this->makeUserWithEmployee(RoleName::Admin);

        $sessionA = $this->makeCompletedSessionWithEvents($reportOfA);
        $adminSession = $this->makeCompletedSessionWithEvents($admin);

        $this->actingAs($reportOfA)->post("/attendance/{$sessionA->id}/corrections", [
            'correction_type' => CorrectionType::WorkMode->value,
            'requested_work_mode' => WorkMode::Remote->value,
            'reason' => 'Worked remotely.',
        ]);
        $this->actingAs($admin)->post("/attendance/{$adminSession->id}/corrections", [
            'correction_type' => CorrectionType::WorkMode->value,
            'requested_work_mode' => WorkMode::Remote->value,
            'reason' => 'Forgot to switch work mode.',
        ]);

        $reportCorrection = AttendanceCorrectionRequest::where('employee_id', $reportOfA->employee->id)->firstOrFail();
        $adminCorrection = AttendanceCorrectionRequest::where('employee_id', $admin->employee->id)->firstOrFail();

        // Employee cannot open review queue or approve
        $this->actingAs($reportOfA)->get('/attendance/corrections')->assertForbidden();
        $this->actingAs($reportOfA)->post("/attendance/corrections/{$reportCorrection->id}/decide", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();

        // Manager B cannot review Manager A's report
        $this->actingAs($managerB)->post("/attendance/corrections/{$reportCorrection->id}/decide", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();

        // Admin cannot approve own correction
        $this->actingAs($admin)->post("/attendance/corrections/{$adminCorrection->id}/decide", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();

        // Manager A queue only contains their direct report's correction
        $this->actingAs($managerA)
            ->get('/attendance/corrections')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Corrections')
                ->where('corrections.total', 1),
            );
    }

    private function makeCompletedSessionWithEvents(User $employeeUser): AttendanceSession
    {
        $inUtc = CarbonImmutable::parse('2026-12-25 04:00:00', 'UTC');
        $outUtc = CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC');

        $session = AttendanceSession::create([
            'employee_id' => $employeeUser->employee->id,
            'work_date' => '2026-12-25',
            'work_mode' => WorkMode::Office,
            'status' => 'clocked_out',
            'clocked_in_at' => $inUtc,
            'clocked_out_at' => $outUtc,
            'total_break_seconds' => 1800,
            'net_work_seconds' => 27000,
            'active_flag' => null,
        ]);

        AttendanceEvent::create([
            'attendance_session_id' => $session->id,
            'employee_id' => $employeeUser->employee->id,
            'event_type' => AttendanceEventType::ClockIn,
            'source' => AttendanceEventSource::Employee,
            'occurred_at' => $inUtc,
            'actor_user_id' => $employeeUser->id,
            'created_at' => $inUtc,
        ]);

        AttendanceEvent::create([
            'attendance_session_id' => $session->id,
            'employee_id' => $employeeUser->employee->id,
            'event_type' => AttendanceEventType::ClockOut,
            'source' => AttendanceEventSource::Employee,
            'occurred_at' => $outUtc,
            'actor_user_id' => $employeeUser->id,
            'created_at' => $outUtc,
        ]);

        return $session;
    }

    private function makeUserWithEmployee(RoleName $role, ?Employee $manager = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'manager_id' => $manager?->id,
        ]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
