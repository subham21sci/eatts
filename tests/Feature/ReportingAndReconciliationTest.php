<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Enums\TaskTimerStatus;
use App\Enums\WorkMode;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportingAndReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_attendance_report_computes_durations_and_handles_overnight_sessions(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        // Overnight session: 2026-12-26 17:00 UTC (22:30 IST) -> 2026-12-27 01:00 UTC (06:30 IST)
        // Gross = 8h (28800s), Break = 30m (1800s), Net = 7.5h (27000s)
        AttendanceSession::create([
            'employee_id' => $employee->employee->id,
            'work_date' => '2026-12-26',
            'work_mode' => WorkMode::Remote,
            'status' => AttendanceStatus::ClockedOut,
            'clocked_in_at' => CarbonImmutable::parse('2026-12-26 17:00:00', 'UTC'),
            'clocked_out_at' => CarbonImmutable::parse('2026-12-27 01:00:00', 'UTC'),
            'total_break_seconds' => 1800,
            'net_work_seconds' => 27000,
            'active_flag' => null,
        ]);

        $this->actingAs($admin)
            ->get('/reports/attendance?from=2026-12-26&to=2026-12-26')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Attendance')
                ->where('rows.total', 1)
                ->where('rows.data.0.gross_seconds', 28800)
                ->where('rows.data.0.total_break_seconds', 1800)
                ->where('rows.data.0.net_work_seconds', 27000),
            );
    }

    public function test_task_time_and_project_reports_aggregate_without_double_counting(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $empA = $this->makeUserWithEmployee(RoleName::Employee);
        $empB = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $admin->id]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'estimated_hours' => 5.00,
            'status' => TaskStatus::Completed,
            'created_by' => $admin->id,
        ]);
        Task::factory()->create([
            'project_id' => $project->id,
            'estimated_hours' => 3.00,
            'status' => TaskStatus::Todo,
            'created_by' => $admin->id,
        ]);

        // Two stopped sessions (3600s + 1800s = 5400s = 1.50h) + 1 running session (excluded from finalized totals)
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empA->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'total_duration_seconds' => 3600,
        ]);
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empB->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'total_duration_seconds' => 1800,
        ]);
        TaskTimeSession::factory()->create([
            'employee_id' => $empA->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'status' => TaskTimerStatus::Running,
        ]);

        $this->actingAs($admin)
            ->get('/reports/time-tracking?from=2026-12-27&to=2026-12-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/TimeTracking')
                ->where('taskRows.0.actual_seconds', 5400)
                ->where('taskRows.0.actual_hours', 1.5)
                ->where('taskRows.0.remaining_hours', 3.5),
            );

        $this->actingAs($admin)
            ->get('/reports/projects')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reports/Projects')
                ->where('rows.0.total_tasks', 2)
                ->where('rows.0.completed_tasks', 1)
                ->where('rows.0.pending_tasks', 1)
                ->where('rows.0.estimated_hours', 8)
                ->where('rows.0.actual_seconds', 5400),
            );
    }

    public function test_reconciliation_handles_normal_zero_negative_and_overlapping_records(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $empNormal = $this->makeUserWithEmployee(RoleName::Employee);
        $empOver = $this->makeUserWithEmployee(RoleName::Employee);
        $empOverlap = $this->makeUserWithEmployee(RoleName::Employee);
        $task = Task::factory()->create(['created_by' => $admin->id]);

        // Normal: 28800s attendance, 18000s tracked => +10800s untracked
        AttendanceSession::factory()->clockedOut()->create([
            'employee_id' => $empNormal->employee->id,
            'work_date' => '2026-12-27',
            'net_work_seconds' => 28800,
        ]);
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empNormal->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'total_duration_seconds' => 18000,
        ]);

        // Exceeds attendance: 3600s attendance, 7200s tracked => -3600s signed (NEVER clamped!)
        AttendanceSession::factory()->clockedOut()->create([
            'employee_id' => $empOver->employee->id,
            'work_date' => '2026-12-27',
            'net_work_seconds' => 3600,
        ]);
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empOver->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'total_duration_seconds' => 7200,
        ]);

        // Overlap detection: two overlapping task sessions
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empOverlap->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'started_at' => CarbonImmutable::parse('2026-12-27 04:00:00', 'UTC'),
            'ended_at' => CarbonImmutable::parse('2026-12-27 06:00:00', 'UTC'),
            'total_duration_seconds' => 7200,
        ]);
        TaskTimeSession::factory()->stopped()->create([
            'employee_id' => $empOverlap->employee->id,
            'task_id' => $task->id,
            'work_date' => '2026-12-27',
            'started_at' => CarbonImmutable::parse('2026-12-27 05:00:00', 'UTC'),
            'ended_at' => CarbonImmutable::parse('2026-12-27 07:00:00', 'UTC'),
            'total_duration_seconds' => 7200,
        ]);

        $response = $this->actingAs($admin)->get('/reports/reconciliation?from=2026-12-27&to=2026-12-27');
        $response->assertOk()->assertInertia(function (Assert $page) use ($empNormal, $empOver, $empOverlap): void {
            $page->component('Reports/Reconciliation');
            $rows = collect($page->toArray()['props']['rows'])->keyBy('employee_id');

            $this->assertSame(10800, $rows[$empNormal->employee->id]['untracked_seconds']);
            $this->assertFalse($rows[$empNormal->employee->id]['exceeds_attendance']);

            $this->assertSame(-3600, $rows[$empOver->employee->id]['untracked_seconds']);
            $this->assertTrue($rows[$empOver->employee->id]['exceeds_attendance']);

            $this->assertTrue($rows[$empOverlap->employee->id]['has_overlap']);
        });
    }

    public function test_employee_cannot_access_reports(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employee)->get('/reports/attendance')->assertForbidden();
        $this->actingAs($employee)->get('/reports/time-tracking')->assertForbidden();
        $this->actingAs($employee)->get('/reports/projects')->assertForbidden();
        $this->actingAs($employee)->get('/reports/reconciliation')->assertForbidden();
    }

    private function makeUserWithEmployee(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
