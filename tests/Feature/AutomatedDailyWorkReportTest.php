<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Attendance\SubmitCorrectionRequestAction;
use App\Enums\ApprovalStatus;
use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Enums\BreakType;
use App\Enums\CorrectionType;
use App\Enums\DailyReportStatus;
use App\Enums\RoleName;
use App\Enums\TaskCommentType;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Enums\WorkMode;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\BreakSession;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\DailyReports\DailyWorkReportGenerator;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class AutomatedDailyWorkReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_automatic_generation_collects_attendance_breaks_tasks_timers_status_and_comments_idempotently(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $projectA = Project::factory()->create(['created_by' => $manager->id, 'code' => 'PRJ-A']);
        $projectB = Project::factory()->create(['created_by' => $manager->id, 'code' => 'PRJ-B']);

        $taskA = Task::factory()->create(['project_id' => $projectA->id, 'created_by' => $manager->id, 'status' => TaskStatus::Completed]);
        $taskB = Task::factory()->create(['project_id' => $projectB->id, 'created_by' => $manager->id, 'status' => TaskStatus::InProgress]);
        $assignedOnlyTask = Task::factory()->create(['project_id' => $projectA->id, 'created_by' => $manager->id, 'status' => TaskStatus::Todo]);

        $workDate = '2026-12-27';
        // 09:00 IST = 03:30 UTC; 18:00 IST = 12:30 UTC (9h gross)
        $inUtc = CarbonImmutable::parse("{$workDate} 09:00:00", 'Asia/Kolkata')->utc();
        $outUtc = CarbonImmutable::parse("{$workDate} 18:00:00", 'Asia/Kolkata')->utc();

        $attendance = AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => $workDate,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => $inUtc,
            'clocked_out_at' => $outUtc,
            'total_break_seconds' => 1800,
            'net_work_seconds' => 30600,
            'active_flag' => null,
        ]);

        AttendanceEvent::create([
            'attendance_session_id' => $attendance->id,
            'employee_id' => $employee->employee->id,
            'event_type' => AttendanceEventType::ClockIn,
            'source' => AttendanceEventSource::Employee,
            'occurred_at' => $inUtc,
            'actor_user_id' => $employee->id,
            'created_at' => $inUtc,
        ]);

        BreakSession::create([
            'attendance_session_id' => $attendance->id,
            'employee_id' => $employee->employee->id,
            'break_type' => BreakType::Lunch,
            'started_at' => $inUtc->addHours(4),
            'ended_at' => $inUtc->addHours(4)->addMinutes(30),
            'duration_seconds' => 1800,
            'active_flag' => null,
        ]);

        TaskAssignment::create([
            'task_id' => $assignedOnlyTask->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $manager->id,
            'assigned_at' => $inUtc->addMinutes(15),
            'active_flag' => 1,
        ]);

        // Multiple sessions across two projects (2h on taskA + 1h on taskB = 3h tracked = 10800s)
        $this->createStoppedSessionWithEvents($employee->employee, $taskA, $inUtc->addHour(), $inUtc->addHours(3), $employee);
        $this->createStoppedSessionWithEvents($employee->employee, $taskB, $inUtc->addHours(5), $inUtc->addHours(6), $employee);

        TaskStatusHistory::create([
            'task_id' => $taskA->id,
            'from_status' => TaskStatus::InProgress,
            'to_status' => TaskStatus::Completed,
            'changed_by' => $employee->id,
            'note' => 'Finished implementation.',
            'changed_at' => $inUtc->addHours(3),
            'created_at' => $inUtc->addHours(3),
        ]);

        TaskComment::create([
            'task_id' => $taskB->id,
            'author_user_id' => $employee->id,
            'comment_type' => TaskCommentType::Blocker,
            'body' => 'Waiting on API credentials.',
            'created_at' => $inUtc->addHours(6),
            'updated_at' => $inUtc->addHours(6),
        ]);

        $generator = app(DailyWorkReportGenerator::class);
        $report = $generator->generateFor($employee->employee, $workDate);

        $this->assertNotNull($report);
        $this->assertSame('auto', $report->source_mode);
        $this->assertSame(DailyReportStatus::Generated, $report->status);
        $this->assertSame(1, $report->generation_version);
        $this->assertFalse($report->has_incomplete_timer);

        $snap = $report->generated_snapshot;
        $this->assertSame(30600, $snap['totals']['net_attendance_seconds']);
        $this->assertSame(1800, $snap['totals']['total_break_seconds']);
        $this->assertSame(10800, $snap['totals']['daily_tracked_seconds']);
        $this->assertSame(19800, $snap['totals']['untracked_seconds']);

        // Assigned-only task must NOT appear in worked_tasks!
        $workedIds = array_column($snap['worked_tasks'], 'task_id');
        $this->assertEqualsCanonicalizing([$taskA->id, $taskB->id], $workedIds);
        $this->assertNotContains($assignedOnlyTask->id, $workedIds);
        $this->assertCount(1, $snap['assigned_tasks']);
        $this->assertCount(1, $snap['completed_tasks']);
        $this->assertCount(1, $snap['blockers']);

        // Idempotent re-run does NOT bump version or duplicate report.
        $second = $generator->generateFor($employee->employee, $workDate);
        $this->assertSame($report->id, $second->id);
        $this->assertSame(1, $second->generation_version);
        $this->assertSame(1, DailyWorkReport::query()->count());
    }

    public function test_timer_crossing_midnight_in_asia_kolkata_splits_duration_accurately(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);

        // 23:00 IST on 2026-12-26 to 01:00 IST on 2026-12-27 (1h each day)
        $startUtc = CarbonImmutable::parse('2026-12-26 23:00:00', 'Asia/Kolkata')->utc();
        $endUtc = CarbonImmutable::parse('2026-12-27 01:00:00', 'Asia/Kolkata')->utc();

        $this->createStoppedSessionWithEvents($employee->employee, $task, $startUtc, $endUtc, $employee);

        $generator = app(DailyWorkReportGenerator::class);
        $day1 = $generator->generateFor($employee->employee, '2026-12-26');
        $day2 = $generator->generateFor($employee->employee, '2026-12-27');

        $this->assertSame(3600, $day1->generated_snapshot['totals']['daily_tracked_seconds']);
        $this->assertSame(3600, $day2->generated_snapshot['totals']['daily_tracked_seconds']);
    }

    public function test_incomplete_timer_is_flagged_and_never_extended_to_end_of_day(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);

        $workDate = '2026-12-27';
        $startUtc = CarbonImmutable::parse("{$workDate} 10:00:00", 'Asia/Kolkata')->utc();
        $pauseUtc = CarbonImmutable::parse("{$workDate} 10:30:00", 'Asia/Kolkata')->utc();
        $resumeUtc = CarbonImmutable::parse("{$workDate} 11:00:00", 'Asia/Kolkata')->utc();

        $session = TaskTimeSession::create([
            'employee_id' => $employee->employee->id,
            'task_id' => $task->id,
            'work_date' => $workDate,
            'status' => TaskTimerStatus::Running,
            'started_at' => $startUtc,
            'accumulated_seconds' => 1800,
            'current_segment_started_at' => $resumeUtc,
            'total_duration_seconds' => 0,
            'active_flag' => 1,
        ]);

        TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $employee->employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Started,
            'occurred_at' => $startUtc,
            'actor_user_id' => $employee->id,
            'created_at' => $startUtc,
        ]);
        TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $employee->employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Paused,
            'occurred_at' => $pauseUtc,
            'actor_user_id' => $employee->id,
            'created_at' => $pauseUtc,
        ]);
        TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $employee->employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Resumed,
            'occurred_at' => $resumeUtc,
            'actor_user_id' => $employee->id,
            'created_at' => $resumeUtc,
        ]);

        $report = app(DailyWorkReportGenerator::class)->generateFor($employee->employee, $workDate);

        $this->assertTrue($report->has_incomplete_timer);
        $this->assertCount(1, $report->generated_snapshot['incomplete_timers']);
        // Only the closed 30-minute segment (1800s) is counted — open segment is NOT extended!
        $this->assertSame(1800, $report->generated_snapshot['totals']['daily_tracked_seconds']);
    }

    public function test_regeneration_preserves_employee_explanations_and_never_overwrites_approved_report(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);
        $workDate = '2026-12-27';

        $generator = app(DailyWorkReportGenerator::class);
        $report = $generator->generateFor($employee->employee, $workDate);

        // Employee adds review notes (system facts untouched).
        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}/review-notes", [
                'employee_explanation' => 'Sprint planning and architecture review.',
                'blockers' => 'None',
                'correction_request_note' => 'Missed clock-out at 18:00.',
            ])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(DailyReportStatus::UnderEmployeeReview, $report->status);

        // Employee cannot manually overwrite auto-generated report facts via legacy PUT /daily-reports/{id}.
        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}", [
                'completed_work' => 'Fabricated work',
            ])
            ->assertRedirect(route('daily-reports.show', $report))
            ->assertSessionHas('error');

        // New activity arrives -> report refreshes, bumping version, preserving employee notes!
        $startUtc = CarbonImmutable::parse("{$workDate} 14:00:00", 'Asia/Kolkata')->utc();
        $this->createStoppedSessionWithEvents($employee->employee, $task, $startUtc, $startUtc->addHour(), $employee);

        $refreshed = $generator->generateFor($employee->employee, $workDate);
        $this->assertSame(2, $refreshed->generation_version);
        $this->assertSame(3600, $refreshed->generated_snapshot['totals']['daily_tracked_seconds']);
        $this->assertSame('Sprint planning and architecture review.', $refreshed->employee_explanation);
        $this->assertSame('Missed clock-out at 18:00.', $refreshed->correction_request_note);

        // Submit -> Manager starts review -> Clarification requested -> Resubmit -> Approved
        $this->actingAs($employee)->post("/daily-reports/{$report->id}/submit")->assertSessionHas('success');
        $this->actingAs($manager)->post("/daily-reports/{$report->id}/start-review")->assertSessionHas('success');
        $this->assertSame(DailyReportStatus::UnderManagerReview, $report->fresh()->status);

        $this->actingAs($manager)
            ->post("/daily-reports/{$report->id}/review", [
                'decision' => ApprovalStatus::ChangesRequested->value,
                'decision_note' => 'Please clarify morning untracked block.',
            ])
            ->assertSessionHas('success');
        $this->assertSame(DailyReportStatus::ClarificationRequested, $report->fresh()->status);
        $this->assertSame('Please clarify morning untracked block.', $report->fresh()->manager_remarks);

        $this->actingAs($employee)->post("/daily-reports/{$report->id}/submit")->assertSessionHas('success');
        $this->actingAs($manager)
            ->post("/daily-reports/{$report->id}/review", [
                'decision' => ApprovalStatus::Approved->value,
                'decision_note' => 'Approved after clarification.',
            ])
            ->assertSessionHas('success');

        $approved = $report->fresh();
        $this->assertSame(DailyReportStatus::Approved, $approved->status);

        // Additional late activity must NOT overwrite the approved historical snapshot!
        $this->createStoppedSessionWithEvents($employee->employee, $task, $startUtc->addHours(2), $startUtc->addHours(4), $employee);
        $afterApproval = $generator->generateFor($employee->employee, $workDate);
        $this->assertSame(2, $afterApproval->generation_version);
        $this->assertSame(3600, $afterApproval->generated_snapshot['totals']['daily_tracked_seconds']);
        $this->assertSame('Approved after clarification.', $afterApproval->manager_remarks);
    }

    public function test_reconciliation_command_is_idempotent_and_generates_only_when_activity_exists(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $activeEmp = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $idleEmp = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $workDate = '2026-12-27';
        $inUtc = CarbonImmutable::parse("{$workDate} 09:30:00", 'Asia/Kolkata')->utc();

        AttendanceSession::create([
            'employee_id' => $activeEmp->employee->id,
            'work_date' => $workDate,
            'work_mode' => WorkMode::Remote,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => $inUtc,
            'active_flag' => 1,
        ]);

        Artisan::call('app:reconcile-daily-work-reports', ['--date' => $workDate]);
        Artisan::call('app:reconcile-daily-work-reports', ['--date' => $workDate]);

        $this->assertSame(1, DailyWorkReport::query()->where('employee_id', $activeEmp->employee->id)->count());
        $this->assertSame(0, DailyWorkReport::query()->where('employee_id', $idleEmp->employee->id)->count());

        $report = DailyWorkReport::query()->where('employee_id', $activeEmp->employee->id)->firstOrFail();
        $this->assertSame(DailyReportStatus::Generated, $report->status);
        $this->assertNull($report->submitted_at);
    }

    public function test_no_task_activity_and_show_endpoint_render_properly_and_block_self_approval(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $otherEmp = $this->makeUserWithEmployee(RoleName::Employee);

        $report = app(DailyWorkReportGenerator::class)->generateFor($admin->employee, '2026-12-27');

        $this->actingAs($admin)
            ->get("/daily-reports/{$report->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('DailyReports/Show')
                ->where('report.source_mode', 'auto')
                ->where('report.generated_snapshot.totals.daily_tracked_seconds', 0)
            );

        // Unauthorized employee cannot view or edit another employee's report.
        $this->actingAs($otherEmp)->get("/daily-reports/{$report->id}")->assertForbidden();
        $this->actingAs($otherEmp)->put("/daily-reports/{$report->id}/review-notes", [
            'employee_explanation' => 'Tamper',
        ])->assertForbidden();

        // Admin cannot approve own submitted auto-generated report.
        $this->actingAs($admin)->post("/daily-reports/{$report->id}/submit")->assertSessionHas('success');
        $this->actingAs($admin)->post("/daily-reports/{$report->id}/review", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();
    }

    public function test_submitting_correction_request_immediately_updates_report_preserves_notes_and_skips_approved(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $previousDate = '2026-12-20';
        $inUtc = CarbonImmutable::parse("{$previousDate} 09:00:00", 'Asia/Kolkata')->utc();
        $outUtc = CarbonImmutable::parse("{$previousDate} 17:00:00", 'Asia/Kolkata')->utc();

        $session = AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => $previousDate,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => $inUtc,
            'clocked_out_at' => $outUtc,
            'total_break_seconds' => 0,
            'net_work_seconds' => 28800,
            'active_flag' => null,
        ]);

        // Generate report for previous date and add employee explanation + correction note.
        $generator = app(DailyWorkReportGenerator::class);
        $report = $generator->generateFor($employee->employee, $previousDate);
        $this->assertFalse($report->has_pending_correction);

        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}/review-notes", [
                'employee_explanation' => 'Attended client workshop.',
                'correction_request_note' => 'Will request clock-out adjustment.',
            ])
            ->assertSessionHas('success');

        // Submit correction request for previous date -> report updates immediately after commit!
        $action = app(SubmitCorrectionRequestAction::class);
        $action->handle($session, $employee, [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => "{$previousDate}T18:00",
            'reason' => 'Stayed an extra hour for workshop.',
        ]);

        $report->refresh();
        $this->assertTrue($report->has_pending_correction);
        $this->assertSame(2, $report->generation_version);
        $this->assertSame('Attended client workshop.', $report->employee_explanation);
        $this->assertSame('Will request clock-out adjustment.', $report->correction_request_note);
        $this->assertTrue(collect($report->generated_snapshot['warnings'])->contains('type', 'pending_correction'));

        // Failed correction transaction (duplicate pending) must NOT bump version or log refresh.
        $auditCountBefore = AuditLog::query()->where('event', 'daily_report.auto_refreshed')->count();
        try {
            $action->handle($session, $employee, [
                'correction_type' => CorrectionType::ClockOut->value,
                'requested_clock_out_at' => "{$previousDate}T18:30",
                'reason' => 'Duplicate pending request',
            ]);
            $this->fail('Expected DomainException for duplicate pending correction.');
        } catch (\DomainException) {
            // Expected.
        }
        $this->assertSame(2, $report->fresh()->generation_version);
        $this->assertSame($auditCountBefore, AuditLog::query()->where('event', 'daily_report.auto_refreshed')->count());

        // Second completed session on same date can submit its own correction request safely.
        $secondSession = AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => $previousDate,
            'work_mode' => WorkMode::Remote,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => CarbonImmutable::parse("{$previousDate} 20:00:00", 'Asia/Kolkata')->utc(),
            'clocked_out_at' => CarbonImmutable::parse("{$previousDate} 21:00:00", 'Asia/Kolkata')->utc(),
            'total_break_seconds' => 0,
            'net_work_seconds' => 3600,
            'active_flag' => null,
        ]);

        $action->handle($secondSession, $employee, [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => "{$previousDate}T21:30",
            'reason' => 'Evening deployment support.',
        ]);

        $this->assertTrue($report->fresh()->has_pending_correction);

        // Approve the report -> subsequent correction request on a third session MUST NOT overwrite snapshot!
        $this->actingAs($employee)->post("/daily-reports/{$report->id}/submit")->assertSessionHas('success');
        $this->actingAs($manager)->post("/daily-reports/{$report->id}/review", [
            'decision' => ApprovalStatus::Approved->value,
            'decision_note' => 'Verified and approved.',
        ])->assertSessionHas('success');

        $approvedVersion = $report->fresh()->generation_version;
        $approvedSnapshot = $report->fresh()->generated_snapshot;

        $thirdSession = AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => $previousDate,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => CarbonImmutable::parse("{$previousDate} 22:00:00", 'Asia/Kolkata')->utc(),
            'clocked_out_at' => CarbonImmutable::parse("{$previousDate} 22:30:00", 'Asia/Kolkata')->utc(),
            'total_break_seconds' => 0,
            'net_work_seconds' => 1800,
            'active_flag' => null,
        ]);

        $action->handle($thirdSession, $employee, [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => "{$previousDate}T22:45",
            'reason' => 'Late correction after approval.',
        ]);

        $finalReport = $report->fresh();
        $this->assertSame(DailyReportStatus::Approved, $finalReport->status);
        $this->assertSame($approvedVersion, $finalReport->generation_version);
        $this->assertSame($approvedSnapshot, $finalReport->generated_snapshot);
        $this->assertSame('Verified and approved.', $finalReport->manager_remarks);
    }

    public function test_reconciliation_handles_inactive_window_employees_idempotency_and_failure_isolation(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $activeEmp = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $recentlyDeactivated = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $longInactive = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        $yesterday = CarbonImmutable::now('Asia/Kolkata')->subDay()->toDateString();
        $inUtc = CarbonImmutable::parse("{$today} 09:00:00", 'Asia/Kolkata')->utc();

        $recentlyDeactivated->employee->update([
            'is_active' => false,
            'deactivated_at' => $inUtc->addHours(2),
        ]);
        $longInactive->employee->update([
            'is_active' => false,
            'deactivated_at' => $inUtc->subDays(10),
        ]);

        AttendanceSession::create([
            'employee_id' => $activeEmp->employee->id,
            'work_date' => $today,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => $inUtc,
            'active_flag' => 1,
        ]);
        AttendanceSession::create([
            'employee_id' => $recentlyDeactivated->employee->id,
            'work_date' => $today,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => $inUtc,
            'active_flag' => 1,
        ]);
        AttendanceSession::create([
            'employee_id' => $longInactive->employee->id,
            'work_date' => $yesterday,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => $inUtc->subDay(),
            'active_flag' => 1,
        ]);

        // Run 2-day window reconciliation twice -> idempotent, zero duplicate logs or version bumps.
        $this->assertSame(0, Artisan::call('app:reconcile-daily-work-reports', ['--days' => 2]));
        $activeReport = DailyWorkReport::query()->where('employee_id', $activeEmp->employee->id)->whereDate('work_date', $today)->firstOrFail();
        $this->assertSame(0, $activeReport->generated_snapshot['totals']['daily_tracked_seconds']);
        $this->assertTrue(DailyWorkReport::query()->where('employee_id', $recentlyDeactivated->employee->id)->whereDate('work_date', $today)->exists());
        $this->assertFalse(DailyWorkReport::query()->where('employee_id', $longInactive->employee->id)->exists());

        $refreshCountBefore = AuditLog::query()->where('event', 'daily_report.auto_refreshed')->count();
        $this->assertSame(0, Artisan::call('app:reconcile-daily-work-reports', ['--days' => 2]));
        $this->assertSame(1, $activeReport->fresh()->generation_version);
        $this->assertSame($refreshCountBefore, AuditLog::query()->where('event', 'daily_report.auto_refreshed')->count());

        // Failure isolation: if one employee throws, other employees still reconcile cleanly.
        Log::spy();
        $failingGenerator = $this->mock(DailyWorkReportGenerator::class);
        $failingGenerator->shouldReceive('generateFor')
            ->andReturnUsing(function (Employee $emp, string $date) use ($activeEmp): ?DailyWorkReport {
                if ($emp->id === $activeEmp->employee->id) {
                    throw new RuntimeException('Simulated generator failure');
                }

                return null;
            });

        $exitCode = Artisan::call('app:reconcile-daily-work-reports', ['--date' => $today]);
        $this->assertSame(1, $exitCode);
        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    public function test_reconciliation_scheduler_is_hourly_with_overlap_lock(): void
    {
        $schedule = app(Schedule::class);
        $event = collect($schedule->events())
            ->first(fn ($scheduledEvent): bool => str_contains((string) $scheduledEvent->command, 'app:reconcile-daily-work-reports --days=2'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(55, $event->expiresAt);
    }

    private function createStoppedSessionWithEvents(
        Employee $employee,
        Task $task,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        User $actor,
    ): TaskTimeSession {
        $seconds = max(0, $endUtc->getTimestamp() - $startUtc->getTimestamp());

        $session = TaskTimeSession::create([
            'employee_id' => $employee->id,
            'task_id' => $task->id,
            'work_date' => $startUtc->setTimezone('Asia/Kolkata')->toDateString(),
            'status' => TaskTimerStatus::Stopped,
            'started_at' => $startUtc,
            'ended_at' => $endUtc,
            'accumulated_seconds' => $seconds,
            'current_segment_started_at' => null,
            'total_duration_seconds' => $seconds,
            'active_flag' => null,
        ]);

        TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Started,
            'occurred_at' => $startUtc,
            'actor_user_id' => $actor->id,
            'created_at' => $startUtc,
        ]);
        TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Stopped,
            'occurred_at' => $endUtc,
            'actor_user_id' => $actor->id,
            'created_at' => $endUtc,
        ]);

        return $session;
    }

    private function makeUserWithEmployee(RoleName $role, ?Employee $manager = null): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role->value);
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'manager_id' => $manager?->id,
        ]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
