<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskTimeTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_start_pause_resume_stop_calculates_duration_excluding_paused_time(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $task = $this->makeAssignedTask($employee);

        // Start at 04:00 UTC (spoofed client timestamp must be ignored)
        $this->travelTo(CarbonImmutable::parse('2026-12-26 04:00:00', 'UTC'));
        $this->actingAs($employee)
            ->post('/time-tracking/start', [
                'task_id' => $task->id,
                'started_at' => '2020-01-01 00:00:00',
                'accumulated_seconds' => 99999,
            ])
            ->assertRedirect(route('time-tracking.index'))
            ->assertSessionHas('success');

        $session = TaskTimeSession::where('employee_id', $employee->employee->id)->firstOrFail();
        $this->assertSame('2026-12-26 04:00:00', $session->started_at->format('Y-m-d H:i:s'));
        $this->assertSame(0, $session->accumulated_seconds);

        // Pause after 25 minutes (1500s)
        $this->travelTo(CarbonImmutable::parse('2026-12-26 04:25:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/pause')->assertSessionHas('success');
        $session->refresh();
        $this->assertSame(TaskTimerStatus::Paused, $session->status);
        $this->assertSame(1500, $session->accumulated_seconds);
        $this->assertNull($session->current_segment_started_at);
        $this->assertSame(1, $session->active_flag);

        // Starting a second timer while paused must be rejected
        $otherTask = $this->makeAssignedTask($employee);
        $this->actingAs($employee)
            ->post('/time-tracking/start', ['task_id' => $otherTask->id])
            ->assertSessionHas('error');

        // Duplicate pause must be rejected
        $this->actingAs($employee)->post('/time-tracking/pause')->assertSessionHas('error');

        // Wait 60 minutes while paused (must NOT accumulate!)
        $this->travelTo(CarbonImmutable::parse('2026-12-26 05:25:00', 'UTC'));
        $this->assertSame(1500, $session->computedDurationSeconds());

        // Resume at 05:25 UTC and check state recovery via GET /time-tracking
        $this->actingAs($employee)->post('/time-tracking/resume')->assertSessionHas('success');
        $this->actingAs($employee)
            ->get('/time-tracking')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeTracking/Index')
                ->where('activeSession.status', TaskTimerStatus::Running->value)
                ->where('activeSession.task.id', $task->id)
                ->where('activeSession.accumulated_seconds', 1500),
            );

        // Stop after another 10 minutes (600s) => total 2100s
        $this->travelTo(CarbonImmutable::parse('2026-12-26 05:35:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/stop')->assertSessionHas('success');

        $session->refresh();
        $this->assertSame(TaskTimerStatus::Stopped, $session->status);
        $this->assertNull($session->active_flag);
        $this->assertSame(2100, $session->total_duration_seconds);
        $this->assertSame(4, TaskTimeEvent::where('task_time_session_id', $session->id)->count());
    }

    public function test_stop_paused_timer_finalizes_accumulated_seconds_only(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $task = $this->makeAssignedTask($employee);

        $this->travelTo(CarbonImmutable::parse('2026-12-26 04:00:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/start', ['task_id' => $task->id]);

        $this->travelTo(CarbonImmutable::parse('2026-12-26 04:10:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/pause');

        // Stop 30 min later — must still equal 600s.
        $this->travelTo(CarbonImmutable::parse('2026-12-26 04:40:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/stop')->assertSessionHas('success');

        $session = TaskTimeSession::firstOrFail();
        $this->assertSame(600, $session->total_duration_seconds);
        $this->assertNull($session->active_flag);
    }

    public function test_switch_task_is_atomic_and_rolls_back_on_invalid_target(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $taskA = $this->makeAssignedTask($employee);
        $taskB = $this->makeAssignedTask($employee);
        $cancelledTask = $this->makeAssignedTask($employee, TaskStatus::Cancelled);

        $this->travelTo(CarbonImmutable::parse('2026-12-26 06:00:00', 'UTC'));
        $this->actingAs($employee)->post('/time-tracking/start', ['task_id' => $taskA->id]);
        $sessionA = TaskTimeSession::firstOrFail();

        // Attempt switch to cancelled task — MUST fail and leave session A running!
        $this->actingAs($employee)
            ->post('/time-tracking/switch', ['task_id' => $cancelledTask->id])
            ->assertSessionHas('error');

        $this->assertSame(TaskTimerStatus::Running, $sessionA->fresh()->status);
        $this->assertSame(1, $sessionA->fresh()->active_flag);
        $this->assertSame(1, TaskTimeSession::count());

        // Valid switch A -> B after 15 minutes (900s)
        $this->travelTo(CarbonImmutable::parse('2026-12-26 06:15:00', 'UTC'));
        $this->actingAs($employee)
            ->post('/time-tracking/switch', ['task_id' => $taskB->id])
            ->assertSessionHas('success');

        $sessionA->refresh();
        $sessionB = TaskTimeSession::where('task_id', $taskB->id)->firstOrFail();

        $this->assertSame(TaskTimerStatus::Stopped, $sessionA->status);
        $this->assertNull($sessionA->active_flag);
        $this->assertSame(900, $sessionA->total_duration_seconds);
        $this->assertSame(TaskTimerStatus::Running, $sessionB->status);
        $this->assertSame(1, $sessionB->active_flag);
        $this->assertDatabaseHas('task_time_events', [
            'task_time_session_id' => $sessionA->id,
            'event_type' => TaskTimeEventType::Switched->value,
        ]);

        // Returning to Task A creates a brand-new session (never overwrites session A).
        $this->travelTo(CarbonImmutable::parse('2026-12-26 06:30:00', 'UTC'));
        $this->actingAs($employee)
            ->post('/time-tracking/switch', ['task_id' => $taskA->id])
            ->assertSessionHas('success');

        $this->assertSame(3, TaskTimeSession::count());
        $this->assertSame(2, TaskTimeSession::where('task_id', $taskA->id)->count());
    }

    public function test_unauthorized_blocked_cancelled_and_archived_tasks_cannot_be_tracked(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $otherEmployee = $this->makeUserWithEmployee(RoleName::Employee);

        $unassignedTask = $this->makeAssignedTask($otherEmployee);
        $blockedTask = $this->makeAssignedTask($employee, TaskStatus::Blocked);
        $cancelledTask = $this->makeAssignedTask($employee, TaskStatus::Cancelled);
        $archivedTask = $this->makeAssignedTask($employee, TaskStatus::InProgress, ProjectStatus::Archived);

        foreach ([$unassignedTask, $blockedTask, $cancelledTask, $archivedTask] as $invalidTask) {
            $this->actingAs($employee)
                ->post('/time-tracking/start', ['task_id' => $invalidTask->id])
                ->assertSessionHas('error');
        }

        $this->assertSame(0, TaskTimeSession::count());
    }

    public function test_time_history_scoping_and_no_edit_or_delete_routes(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $emp = $this->makeUserWithEmployee(RoleName::Employee);

        $managerProject = Project::factory()->create(['created_by' => $manager->id]);
        $otherProject = Project::factory()->create(['created_by' => $admin->id]);

        ProjectMember::factory()->create(['project_id' => $managerProject->id, 'employee_id' => $emp->employee->id, 'added_by' => $manager->id]);
        ProjectMember::factory()->create(['project_id' => $otherProject->id, 'employee_id' => $emp->employee->id, 'added_by' => $admin->id]);

        $managerTask = Task::factory()->create(['project_id' => $managerProject->id, 'created_by' => $manager->id]);
        $otherTask = Task::factory()->create(['project_id' => $otherProject->id, 'created_by' => $admin->id]);

        $s1 = TaskTimeSession::factory()->stopped()->create(['employee_id' => $emp->employee->id, 'task_id' => $managerTask->id]);
        TaskTimeSession::factory()->stopped()->create(['employee_id' => $emp->employee->id, 'task_id' => $otherTask->id]);

        // Employee forbidden on team history
        $this->actingAs($emp)->get('/time-tracking/history')->assertForbidden();

        // Manager sees only sessions inside assigned/created projects
        $this->actingAs($manager)
            ->get('/time-tracking/history')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeTracking/History')
                ->where('sessions.total', 1)
                ->where('sessions.data.0.id', $s1->id),
            );

        // Admin sees both sessions
        $this->actingAs($admin)
            ->get('/time-tracking/history')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TimeTracking/History')
                ->where('sessions.total', 2),
            );

        // No update/delete endpoints on time sessions
        $this->actingAs($emp)->delete("/time-tracking/{$s1->id}")->assertStatus(404);
        $this->actingAs($admin)->put("/time-tracking/{$s1->id}", ['total_duration_seconds' => 1])->assertStatus(404);
    }

    private function makeUserWithEmployee(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $user->setRelation('employee', $employee);

        return $user;
    }

    private function makeAssignedTask(
        User $employeeUser,
        TaskStatus $status = TaskStatus::InProgress,
        ProjectStatus $projectStatus = ProjectStatus::Active,
    ): Task {
        $project = Project::factory()->create([
            'status' => $projectStatus,
            'created_by' => $employeeUser->id,
        ]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employeeUser->employee->id,
            'added_by' => $employeeUser->id,
        ]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'status' => $status,
            'created_by' => $employeeUser->id,
        ]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employeeUser->employee->id,
            'assigned_by' => $employeeUser->id,
        ]);

        return $task;
    }
}
