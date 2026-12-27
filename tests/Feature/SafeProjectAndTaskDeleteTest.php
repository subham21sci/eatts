<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Enums\TaskCommentType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\TaskTimeSession;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SafeProjectAndTaskDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_delete_empty_project_but_manager_and_employee_cannot(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $manager->employee->id,
            'added_by' => $manager->id,
        ]);

        $this->actingAs($employee)->delete("/projects/{$project->id}")->assertForbidden();
        $this->actingAs($manager)->delete("/projects/{$project->id}")->assertForbidden();

        $this->actingAs($admin)
            ->delete("/projects/{$project->id}")
            ->assertRedirect(route('projects.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseMissing('project_members', ['project_id' => $project->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'project.deleted',
            'auditable_id' => $project->id,
        ]);
    }

    public function test_project_with_tasks_cannot_be_deleted(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $task = Task::factory()->create(['created_by' => $admin->id]);
        $project = $task->project;

        $this->actingAs($admin)
            ->get("/projects/{$project->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canDelete', true)
                ->where('deleteBlockReason', 'Projects that contain tasks cannot be deleted. Archive the project instead.'),
            );

        $this->actingAs($admin)
            ->delete("/projects/{$project->id}")
            ->assertSessionHas('error');

        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }

    public function test_archived_projects_are_hidden_by_default_and_shown_when_toggled(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $activeProject = Project::factory()->create(['status' => ProjectStatus::Active, 'created_by' => $admin->id]);
        $archivedProject = Project::factory()->create([
            'status' => ProjectStatus::Archived,
            'archived_at' => now('UTC'),
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/projects')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('projects.total', 1)
                ->where('projects.data.0.id', $activeProject->id),
            );

        $this->actingAs($admin)
            ->get('/projects?include_archived=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('projects.total', 2),
            );

        $this->actingAs($admin)
            ->get('/projects?status=archived')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('projects.total', 1)
                ->where('projects.data.0.id', $archivedProject->id),
            );
    }

    public function test_owning_manager_and_admin_can_delete_unused_task_with_audit_log(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $otherManager = $this->makeUserWithEmployee(RoleName::Manager);
        $member = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $member->employee->id,
            'added_by' => $manager->id,
        ]);

        $this->actingAs($manager)->post("/projects/{$project->id}/tasks", [
            'title' => 'Duplicate draft task',
            'priority' => TaskPriority::Low->value,
            'assignee_ids' => [$member->employee->id],
        ])->assertSessionHas('success');

        $task = Task::firstOrFail();

        $this->actingAs($member)->delete("/tasks/{$task->id}")->assertForbidden();
        $this->actingAs($otherManager)->delete("/tasks/{$task->id}")->assertForbidden();

        $this->actingAs($manager)
            ->delete("/tasks/{$task->id}")
            ->assertRedirect(route('projects.show', $project->id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
        $this->assertDatabaseMissing('task_assignments', ['task_id' => $task->id]);
        $this->assertDatabaseMissing('task_status_histories', ['task_id' => $task->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'task.deleted',
            'auditable_id' => $task->id,
        ]);

        // Admin can also delete an unused task on any project.
        $secondTask = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);
        $this->actingAs($admin)
            ->delete("/tasks/{$secondTask->id}")
            ->assertRedirect(route('projects.show', $project->id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tasks', ['id' => $secondTask->id]);
    }

    public function test_task_with_history_cannot_be_deleted(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $admin->id]);
        $withTimer = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        TaskTimeSession::factory()->create([
            'task_id' => $withTimer->id,
            'employee_id' => $employee->employee->id,
        ]);
        $this->actingAs($admin)->delete("/tasks/{$withTimer->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('tasks', ['id' => $withTimer->id]);

        $withComment = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        TaskComment::create([
            'task_id' => $withComment->id,
            'author_user_id' => $admin->id,
            'comment_type' => TaskCommentType::Comment,
            'body' => 'Work started.',
        ]);
        $this->actingAs($admin)->delete("/tasks/{$withComment->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('tasks', ['id' => $withComment->id]);

        $withTransition = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        TaskStatusHistory::create([
            'task_id' => $withTransition->id,
            'from_status' => TaskStatus::Todo,
            'to_status' => TaskStatus::InProgress,
            'changed_by' => $admin->id,
            'changed_at' => now('UTC'),
            'created_at' => now('UTC'),
        ]);
        $this->actingAs($admin)->delete("/tasks/{$withTransition->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('tasks', ['id' => $withTransition->id]);

        $withReport = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        $report = DailyWorkReport::factory()->create(['employee_id' => $employee->employee->id]);
        DB::table('daily_work_report_tasks')->insert([
            'daily_work_report_id' => $report->id,
            'task_id' => $withReport->id,
            'created_at' => now('UTC'),
        ]);
        $this->actingAs($admin)->delete("/tasks/{$withReport->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('tasks', ['id' => $withReport->id]);
    }

    public function test_cancelled_tasks_are_hidden_by_default_and_shown_when_toggled(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $project = Project::factory()->create(['created_by' => $admin->id]);
        $openTask = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::Todo,
            'created_by' => $admin->id,
        ]);
        $cancelledTask = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::Cancelled,
            'cancelled_at' => now('UTC'),
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $openTask->id),
            );

        $this->actingAs($admin)
            ->get('/tasks?include_cancelled=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 2),
            );

        $this->actingAs($admin)
            ->get('/tasks?status=cancelled')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $cancelledTask->id),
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
