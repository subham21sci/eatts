<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Enums\TaskTimeEventType;
use App\Enums\TaskTimerStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskTimeSession;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompletedTaskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_completing_task_auto_stops_running_timer(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'added_by' => $manager->id,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::InProgress,
            'created_by' => $manager->id,
        ]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $manager->id,
        ]);

        $this->actingAs($employee)
            ->post('/time-tracking/start', ['task_id' => $task->id])
            ->assertSessionHas('success');

        $session = TaskTimeSession::firstOrFail();
        $this->assertSame(TaskTimerStatus::Running, $session->status);

        $this->travel(120)->seconds();

        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/status", ['status' => TaskStatus::Completed->value])
            ->assertSessionHas('success');

        $session->refresh();
        $this->assertSame(TaskTimerStatus::Stopped, $session->status);
        $this->assertNull($session->active_flag);
        $this->assertNotNull($session->ended_at);
        $this->assertGreaterThanOrEqual(119, $session->total_duration_seconds);

        $this->assertDatabaseHas('task_time_events', [
            'task_time_session_id' => $session->id,
            'event_type' => TaskTimeEventType::Stopped->value,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'task.status_changed',
            'auditable_id' => $task->id,
        ]);
    }

    public function test_cancelling_task_auto_stops_paused_timer(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'added_by' => $manager->id,
        ]);

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::InProgress,
            'created_by' => $manager->id,
        ]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $manager->id,
        ]);

        $session = TaskTimeSession::factory()->paused()->create([
            'employee_id' => $employee->employee->id,
            'task_id' => $task->id,
        ]);

        $this->actingAs($manager)
            ->post("/tasks/{$task->id}/status", [
                'status' => TaskStatus::Cancelled->value,
                'note' => 'Scope dropped.',
            ])
            ->assertSessionHas('success');

        $session->refresh();
        $this->assertSame(TaskTimerStatus::Stopped, $session->status);
        $this->assertNull($session->active_flag);
        $this->assertSame(900, $session->total_duration_seconds);
    }

    public function test_reopening_completed_task_requires_reason_and_marks_was_reopened(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $task = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::Completed,
            'completed_at' => now('UTC'),
            'created_by' => $manager->id,
        ]);

        // Reopen without reason must be rejected.
        $this->actingAs($manager)
            ->post("/tasks/{$task->id}/status", [
                'status' => TaskStatus::InProgress->value,
                'note' => '   ',
            ])
            ->assertSessionHas('error');

        $this->assertSame(TaskStatus::Completed, $task->fresh()->status);

        // Reopen with reason succeeds and flags was_reopened.
        $this->actingAs($manager)
            ->post("/tasks/{$task->id}/status", [
                'status' => TaskStatus::InProgress->value,
                'note' => 'QA reported regression on mobile layout.',
            ])
            ->assertSessionHas('success');

        $this->actingAs($manager)
            ->get("/tasks/{$task->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('task.status', TaskStatus::InProgress->value)
                ->where('task.was_reopened', true),
            );

        $this->actingAs($manager)
            ->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 1)
                ->where('tasks.data.0.was_reopened', true),
            );
    }

    public function test_task_and_project_pages_separate_active_completed_and_cancelled_tabs(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $project = Project::factory()->create(['created_by' => $admin->id]);

        $activeTask = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::InProgress,
            'created_by' => $admin->id,
        ]);
        $completedTask = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::Completed,
            'completed_at' => now('UTC'),
            'created_by' => $admin->id,
        ]);
        $cancelledTask = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::Cancelled,
            'cancelled_at' => now('UTC'),
            'created_by' => $admin->id,
        ]);

        // /tasks defaults to active only.
        $this->actingAs($admin)
            ->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.view', 'active')
                ->where('viewCounts.active', 1)
                ->where('viewCounts.completed', 1)
                ->where('viewCounts.cancelled', 1)
                ->where('viewCounts.all', 3)
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $activeTask->id),
            );

        $this->actingAs($admin)
            ->get('/tasks?view=completed')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $completedTask->id),
            );

        $this->actingAs($admin)
            ->get('/tasks?view=cancelled')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $cancelledTask->id),
            );

        // /projects/{id} defaults to active tasks and supports task_view tabs.
        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('taskView', 'active')
                ->has('tasks', 1)
                ->where('tasks.0.id', $activeTask->id),
            );

        $this->actingAs($admin)
            ->get("/projects/{$project->id}?task_view=completed")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('taskView', 'completed')
                ->has('tasks', 1)
                ->where('tasks.0.id', $completedTask->id),
            );
    }

    private function makeUserWithEmployee(RoleName $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role->value);
        Employee::factory()->create(['user_id' => $user->id]);

        return $user->fresh('employee');
    }
}
