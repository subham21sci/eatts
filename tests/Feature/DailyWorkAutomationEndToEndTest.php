<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Attendance\DecideCorrectionRequestAction;
use App\Actions\Attendance\SubmitCorrectionRequestAction;
use App\Enums\ApprovalStatus;
use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Enums\BreakType;
use App\Enums\CorrectionType;
use App\Enums\DailyReportStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Enums\WorkMode;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\DailyReports\DailyWorkActivityCollector;
use App\Services\DailyReports\DailyWorkReportGenerator;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class DailyWorkAutomationEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_scenario_a_full_normal_working_day_end_to_end(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $project = Project::factory()->create(['created_by' => $manager->id, 'code' => 'E2E-1']);
        ProjectMember::create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'project_role' => ProjectMemberRole::Member,
            'added_by' => $manager->id,
            'joined_at' => CarbonImmutable::parse('2026-12-27 08:00:00', 'Asia/Kolkata')->utc(),
            'active_flag' => 1,
        ]);

        $task1 = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id, 'title' => 'Task One']);
        $task2 = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id, 'title' => 'Task Two']);
        $task3 = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id, 'title' => 'Task Three']);
        $unworkedAssigned = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id, 'title' => 'Backlog Task']);

        $base = CarbonImmutable::parse('2026-12-27 09:00:00', 'Asia/Kolkata')->utc();
        $this->travelTo($base);

        // 1-2. Employee logs in & clocks in
        $this->actingAs($employee)
            ->post('/attendance/clock-in', ['work_mode' => WorkMode::Office->value])
            ->assertRedirect();

        // 3. Manager assigns 4 tasks (3 will be worked on, 1 remains assigned-only)
        foreach ([$task1, $task2, $task3, $unworkedAssigned] as $task) {
            $this->actingAs($manager)
                ->post("/tasks/{$task->id}/assignments", ['assignee_ids' => [$employee->employee->id]])
                ->assertRedirect();
        }

        // 4. Start Task 1 timer at 09:10 IST
        $this->travelTo($base->addMinutes(10));
        $this->actingAs($employee)->post('/time-tracking/start', ['task_id' => $task1->id])->assertRedirect();

        // 5. Pause Task 1 at 09:40 IST (30m tracked)
        $this->travelTo($base->addMinutes(40));
        $this->actingAs($employee)->post('/time-tracking/pause')->assertRedirect();

        // 6. Take 20m lunch break (09:40 -> 10:00 IST)
        $this->actingAs($employee)->post('/attendance/breaks/start', ['break_type' => BreakType::Lunch->value])->assertRedirect();
        $this->travelTo($base->addMinutes(60));
        $this->actingAs($employee)->post('/attendance/breaks/end')->assertRedirect();

        // 7. Resume Task 1 at 10:00 IST -> stop at 10:30 IST (another 30m -> total Task 1 = 60m = 3600s)
        $this->actingAs($employee)->post('/time-tracking/resume')->assertRedirect();
        $this->travelTo($base->addMinutes(90));
        $this->actingAs($employee)->post('/time-tracking/stop')->assertRedirect();

        // 8. Complete Task 1
        $this->actingAs($employee)->post("/tasks/{$task1->id}/status", [
            'status' => TaskStatus::Completed->value,
            'note' => 'Task 1 done.',
        ])->assertRedirect();

        // 9. Start Task 2 at 10:30 IST -> run for 45m -> switch to Task 3 at 11:15 IST
        $this->actingAs($employee)->post('/time-tracking/start', ['task_id' => $task2->id])->assertRedirect();
        $this->travelTo($base->addMinutes(135));
        $this->actingAs($employee)->post('/time-tracking/switch', ['task_id' => $task3->id])->assertRedirect();

        // 10-11. Run Task 3 for 15m -> stop at 11:30 IST -> complete Task 3
        $this->travelTo($base->addMinutes(150));
        $this->actingAs($employee)->post('/time-tracking/stop')->assertRedirect();
        $this->actingAs($employee)->post("/tasks/{$task3->id}/status", [
            'status' => TaskStatus::Completed->value,
            'note' => 'Task 3 done.',
        ])->assertRedirect();

        // 12. Clock out at 12:00 IST (3h gross = 10800s; break = 1200s; net = 9600s; tracked = 3600+2700+900 = 7200s)
        $this->travelTo($base->addMinutes(180));
        $this->actingAs($employee)->post('/attendance/clock-out')->assertRedirect();

        // Verify report was auto-generated WITHOUT employee ever visiting /daily-reports!
        $report = DailyWorkReport::query()
            ->where('employee_id', $employee->employee->id)
            ->whereDate('work_date', '2026-12-27')
            ->firstOrFail();

        $this->assertSame('auto', $report->source_mode);
        $this->assertSame(DailyReportStatus::Generated, $report->status);
        $this->assertNull($report->submitted_at);

        $snap = $report->generated_snapshot;
        $this->assertSame(10800, $snap['totals']['gross_attendance_seconds']);
        $this->assertSame(1200, $snap['totals']['total_break_seconds']);
        $this->assertSame(9600, $snap['totals']['net_attendance_seconds']);
        $this->assertSame(7200, $snap['totals']['daily_tracked_seconds']);
        $this->assertSame(2400, $snap['totals']['untracked_seconds']);
        $this->assertFalse($snap['totals']['has_overlap']);
        $this->assertFalse($snap['totals']['has_incomplete_timer']);

        // Task-wise durations
        $durations = collect($snap['task_time_summary'])->pluck('tracked_seconds', 'task_id')->all();
        $this->assertSame(3600, $durations[$task1->id]);
        $this->assertSame(2700, $durations[$task2->id]);
        $this->assertSame(900, $durations[$task3->id]);

        // Assigned vs Worked separation
        $workedIds = array_column($snap['worked_tasks'], 'task_id');
        $assignedIds = array_column($snap['assigned_tasks'], 'task_id');
        $this->assertCount(4, $assignedIds);
        $this->assertEqualsCanonicalizing([$task1->id, $task2->id, $task3->id], $workedIds);
        $this->assertNotContains($unworkedAssigned->id, $workedIds);

        // Completed tasks accurate
        $completedIds = array_column($snap['completed_tasks'], 'task_id');
        $this->assertEqualsCanonicalizing([$task1->id, $task3->id], $completedIds);

        // Timeline strictly chronological
        $timestamps = array_column($snap['timeline'], 'occurred_at');
        $sorted = $timestamps;
        sort($sorted);
        $this->assertSame($sorted, $timestamps);

        $this->travelBack();
    }

    public function test_scenario_b_and_c_never_opened_and_no_tracked_tasks(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'project_role' => ProjectMemberRole::Member,
            'added_by' => $manager->id,
            'joined_at' => CarbonImmutable::parse('2026-12-27 08:00:00', 'Asia/Kolkata')->utc(),
            'active_flag' => 1,
        ]);
        $assignedTask = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);
        $this->actingAs($manager)->post("/tasks/{$assignedTask->id}/assignments", ['assignee_ids' => [$employee->employee->id]]);

        $base = CarbonImmutable::parse('2026-12-27 09:00:00', 'Asia/Kolkata')->utc();
        $this->travelTo($base);
        $this->actingAs($employee)->post('/attendance/clock-in', ['work_mode' => WorkMode::Remote->value]);

        // Multiple breaks
        $this->travelTo($base->addHours(2));
        $this->actingAs($employee)->post('/attendance/breaks/start', ['break_type' => BreakType::Short->value]);
        $this->travelTo($base->addHours(2)->addMinutes(10));
        $this->actingAs($employee)->post('/attendance/breaks/end');

        $this->travelTo($base->addHours(4));
        $this->actingAs($employee)->post('/attendance/breaks/start', ['break_type' => BreakType::Lunch->value]);
        $this->travelTo($base->addHours(4)->addMinutes(30));
        $this->actingAs($employee)->post('/attendance/breaks/end');

        $this->travelTo($base->addHours(8));
        $this->actingAs($employee)->post('/attendance/clock-out');

        // Employee never visits /daily-reports; run reconciliation
        $this->assertSame(0, Artisan::call('app:reconcile-daily-work-reports', ['--date' => '2026-12-27']));

        $report = DailyWorkReport::query()
            ->where('employee_id', $employee->employee->id)
            ->whereDate('work_date', '2026-12-27')
            ->firstOrFail();

        $this->assertSame(DailyReportStatus::Generated, $report->status);
        $this->assertNull($report->submitted_at);
        $this->assertSame(0, $report->generated_snapshot['totals']['daily_tracked_seconds']);
        $this->assertSame(2400, $report->generated_snapshot['totals']['total_break_seconds']);
        $this->assertSame(26400, $report->generated_snapshot['totals']['net_attendance_seconds']);
        $this->assertCount(0, $report->generated_snapshot['worked_tasks']);
        $this->assertCount(0, $report->generated_snapshot['completed_tasks']);
        $this->assertCount(1, $report->generated_snapshot['assigned_tasks']);

        $this->travelBack();
    }

    public function test_correction_approval_and_rejection_update_report_and_preserve_immutable_events(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $workDate = '2026-12-22';
        $inUtc = CarbonImmutable::parse("{$workDate} 09:00:00", 'Asia/Kolkata')->utc();
        $outUtc = CarbonImmutable::parse("{$workDate} 17:00:00", 'Asia/Kolkata')->utc();

        $session = AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => $workDate,
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => $inUtc,
            'clocked_out_at' => $outUtc,
            'total_break_seconds' => 0,
            'net_work_seconds' => 28800,
            'active_flag' => null,
        ]);

        // Submit & reject correction -> has_pending_correction clears cleanly
        $submitAction = app(SubmitCorrectionRequestAction::class);
        $decideAction = app(DecideCorrectionRequestAction::class);

        $correction1 = $submitAction->handle($session, $employee, [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => "{$workDate}T18:00",
            'reason' => 'First request',
        ]);
        $report = DailyWorkReport::query()->where('employee_id', $employee->employee->id)->whereDate('work_date', $workDate)->firstOrFail();
        $this->assertTrue($report->has_pending_correction);

        $decideAction->handle($correction1, $manager, ApprovalStatus::Rejected, 'Not confirmed.');
        $this->assertFalse($report->fresh()->has_pending_correction);
        $this->assertSame(28800, $report->fresh()->generated_snapshot['totals']['net_attendance_seconds']);

        // Submit & approve correction -> effective attendance updates in report snapshot!
        $correction2 = $submitAction->handle($session->fresh(), $employee, [
            'correction_type' => CorrectionType::ClockOut->value,
            'requested_clock_out_at' => "{$workDate}T19:00",
            'reason' => 'Verified overtime.',
        ]);
        $decideAction->handle($correction2, $manager, ApprovalStatus::Approved, 'Approved.');

        $updatedReport = $report->fresh();
        $this->assertFalse($updatedReport->has_pending_correction);
        $this->assertSame(36000, $updatedReport->generated_snapshot['totals']['net_attendance_seconds']);
    }

    public function test_security_payload_tampering_scope_isolation_and_append_only_events(): void
    {
        $managerA = $this->makeUserWithEmployee(RoleName::Manager);
        $managerB = $this->makeUserWithEmployee(RoleName::Manager);
        $empA = $this->makeUserWithEmployee(RoleName::Employee, $managerA->employee);
        $empB = $this->makeUserWithEmployee(RoleName::Employee, $managerB->employee);

        $report = app(DailyWorkReportGenerator::class)->generateFor($empA->employee, '2026-12-27')->fresh();
        $originalSnapshot = $report->generated_snapshot;

        // Tampering payload fields on review-notes must NOT modify system-generated facts or status/remarks.
        $this->actingAs($empA)
            ->put("/daily-reports/{$report->id}/review-notes", [
                'employee_explanation' => 'Valid explanation.',
                'generated_snapshot' => ['totals' => ['daily_tracked_seconds' => 999999]],
                'source_mode' => 'manual',
                'status' => DailyReportStatus::Approved->value,
                'manager_remarks' => 'Fake manager approval',
                'reviewed_by' => $managerA->id,
            ])
            ->assertSessionHas('success');

        $fresh = $report->fresh();
        $this->assertSame($originalSnapshot, $fresh->generated_snapshot);
        $this->assertSame('auto', $fresh->source_mode);
        $this->assertSame(DailyReportStatus::UnderEmployeeReview, $fresh->status);
        $this->assertNull($fresh->manager_remarks);
        $this->assertNull($fresh->reviewed_by);

        // Unauthorized employee B cannot submit/view/edit A's report; Manager B cannot access A's report.
        $this->actingAs($empB)->post("/daily-reports/{$report->id}/submit")->assertForbidden();
        $this->actingAs($empB)->get("/daily-reports/{$report->id}")->assertForbidden();
        $this->actingAs($managerB)->get("/daily-reports/{$report->id}")->assertForbidden();

        // Manager A sees A's submitted report in Review Queue; Manager B does not.
        $this->actingAs($empA)->post("/daily-reports/{$report->id}/submit")->assertSessionHas('success');

        $this->actingAs($managerA)
            ->get('/daily-reports/reviews?status=reviewable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.total', 1));

        $this->actingAs($managerB)
            ->get('/daily-reports/reviews?status=reviewable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.total', 0));

        // Append-only event models reject mutation.
        $session = AttendanceSession::create([
            'employee_id' => $empA->employee->id,
            'work_date' => '2026-12-27',
            'work_mode' => WorkMode::Office,
            'status' => AttendanceStatus::ClockedIn,
            'clocked_in_at' => now('UTC'),
            'active_flag' => 1,
        ]);
        $attEvent = AttendanceEvent::create([
            'attendance_session_id' => $session->id,
            'employee_id' => $empA->employee->id,
            'event_type' => AttendanceEventType::ClockIn,
            'source' => AttendanceEventSource::Employee,
            'occurred_at' => now('UTC'),
            'actor_user_id' => $empA->id,
            'created_at' => now('UTC'),
        ]);

        try {
            $attEvent->delete();
            $this->fail('Expected LogicException when deleting AttendanceEvent.');
        } catch (LogicException) {
            // Expected.
        }

        $project = Project::factory()->create(['created_by' => $managerA->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $managerA->id]);
        $timeSession = TaskTimeSession::create([
            'employee_id' => $empA->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'status' => TaskTimerStatus::Stopped,
            'started_at' => now('UTC')->subHour(),
            'ended_at' => now('UTC'),
            'accumulated_seconds' => 3600,
            'total_duration_seconds' => 3600,
            'active_flag' => null,
        ]);
        $timeEvent = TaskTimeEvent::create([
            'task_time_session_id' => $timeSession->id,
            'employee_id' => $empA->employee->id,
            'task_id' => $task->id,
            'event_type' => TaskTimeEventType::Started,
            'occurred_at' => now('UTC')->subHour(),
            'actor_user_id' => $empA->id,
            'created_at' => now('UTC')->subHour(),
        ]);

        $this->expectException(LogicException::class);
        $timeEvent->update(['event_type' => TaskTimeEventType::Stopped]);
    }

    public function test_activity_collector_uses_bounded_queries_without_n_plus_one(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);

        for ($i = 0; $i < 5; $i++) {
            $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);
            TaskTimeSession::create([
                'employee_id' => $employee->employee->id,
                'task_id' => $task->id,
                'work_date' => '2026-12-27',
                'status' => TaskTimerStatus::Stopped,
                'started_at' => CarbonImmutable::parse('2026-12-27 10:00:00', 'Asia/Kolkata')->utc()->addMinutes($i * 20),
                'ended_at' => CarbonImmutable::parse('2026-12-27 10:15:00', 'Asia/Kolkata')->utc()->addMinutes($i * 20),
                'accumulated_seconds' => 900,
                'total_duration_seconds' => 900,
                'active_flag' => null,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DailyWorkActivityCollector::class)->collect($employee->employee, '2026-12-27');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Constant bounded queries regardless of task/session count (no N+1).
        $this->assertLessThanOrEqual(15, $queryCount, "Expected bounded query count, got {$queryCount}");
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
