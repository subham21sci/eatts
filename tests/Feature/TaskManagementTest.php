<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\TaskCommentType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskStatusHistory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_manager_can_create_task_and_assign_to_project_members_only(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $memberEmp = $this->makeUserWithEmployee(RoleName::Employee);
        $outsiderEmp = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $memberEmp->employee->id,
            'added_by' => $manager->id,
        ]);

        // Assigning non-member must fail.
        $this->actingAs($manager)
            ->post("/projects/{$project->id}/tasks", [
                'title' => 'Should Fail',
                'priority' => TaskPriority::High->value,
                'assignee_ids' => [$outsiderEmp->employee->id],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, Task::count());

        // Assigning active project member succeeds.
        $this->actingAs($manager)
            ->post("/projects/{$project->id}/tasks", [
                'title' => 'Build Task Module',
                'description' => 'Implement core workflows.',
                'priority' => TaskPriority::Critical->value,
                'estimated_hours' => 8.5,
                'due_date' => '2027-01-15',
                'assignee_ids' => [$memberEmp->employee->id],
            ])
            ->assertSessionHas('success');

        $task = Task::firstOrFail();
        $this->assertTrue($task->isAssignedToEmployee($memberEmp->employee->id));
        $this->assertSame('8.50', (string) $task->estimated_hours);
        $this->assertDatabaseHas('task_status_histories', [
            'task_id' => $task->id,
            'from_status' => null,
            'to_status' => TaskStatus::Todo->value,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'task.created', 'auditable_id' => $task->id]);
    }

    public function test_employee_access_and_restricted_field_protection(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $assigned = $this->makeUserWithEmployee(RoleName::Employee);
        $other = $this->makeUserWithEmployee(RoleName::Employee);
        $project = Project::factory()->create(['created_by' => $admin->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $assigned->employee->id,
            'added_by' => $admin->id,
        ]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $assigned->employee->id,
            'assigned_by' => $admin->id,
        ]);

        // Unassigned employee cannot see task.
        $this->actingAs($other)->get("/tasks/{$task->id}")->assertForbidden();
        $this->actingAs($other)->post("/tasks/{$task->id}/status", ['status' => TaskStatus::InProgress->value])->assertForbidden();

        // Assigned employee sees only own task in dashboard.
        $this->actingAs($assigned)
            ->get('/tasks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->where('tasks.total', 1)
                ->where('tasks.data.0.id', $task->id),
            );

        // Assigned employee cannot modify metadata, estimated_hours, or assignments.
        $this->actingAs($assigned)->get("/tasks/{$task->id}/edit")->assertForbidden();
        $this->actingAs($assigned)->put("/tasks/{$task->id}", [
            'title' => 'Tampered',
            'priority' => TaskPriority::Low->value,
            'estimated_hours' => 999,
        ])->assertForbidden();
        $this->actingAs($assigned)->post("/tasks/{$task->id}/assignments", [
            'assignee_ids' => [$assigned->employee->id],
        ])->assertForbidden();

        // Assigned employee cannot cancel a task.
        $this->actingAs($assigned)
            ->post("/tasks/{$task->id}/status", ['status' => TaskStatus::Cancelled->value])
            ->assertSessionHas('error');

        $this->assertSame(TaskStatus::Todo, $task->fresh()->status);
    }

    public function test_status_workflow_blocker_note_completion_and_reopen_history(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'added_by' => $manager->id,
        ]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $manager->id,
        ]);

        // Blocking without explanation is rejected.
        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/status", ['status' => TaskStatus::Blocked->value, 'note' => ''])
            ->assertSessionHas('error');

        // Blocking with explanation creates history + blocker comment.
        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/status", [
                'status' => TaskStatus::Blocked->value,
                'note' => 'Waiting on API credentials.',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'comment_type' => TaskCommentType::Blocker->value,
            'body' => 'Waiting on API credentials.',
        ]);

        // Employee completes task.
        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/status", ['status' => TaskStatus::Completed->value])
            ->assertSessionHas('success');
        $this->assertNotNull($task->fresh()->completed_at);

        // Employee cannot reopen completed task.
        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/status", ['status' => TaskStatus::InProgress->value])
            ->assertSessionHas('error');

        // Manager reopens completed task with history entry & audit log.
        $this->actingAs($manager)
            ->post("/tasks/{$task->id}/status", [
                'status' => TaskStatus::InProgress->value,
                'note' => 'QA found an edge case.',
            ])
            ->assertSessionHas('success');

        $task->refresh();
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertNull($task->completed_at);
        $this->assertSame(3, TaskStatusHistory::where('task_id', $task->id)->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'task.reopened', 'auditable_id' => $task->id]);
    }

    public function test_task_reassignment_preserves_assignment_history_and_validates_membership(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $empA = $this->makeUserWithEmployee(RoleName::Employee);
        $empB = $this->makeUserWithEmployee(RoleName::Employee);
        $nonMember = $this->makeUserWithEmployee(RoleName::Employee);

        $project = Project::factory()->create(['created_by' => $admin->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'employee_id' => $empA->employee->id, 'added_by' => $admin->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'employee_id' => $empB->employee->id, 'added_by' => $admin->id]);

        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        $origAssignment = TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $empA->employee->id,
            'assigned_by' => $admin->id,
        ]);

        // Non-member rejected.
        $this->actingAs($admin)
            ->post("/tasks/{$task->id}/assignments", ['assignee_ids' => [$nonMember->employee->id]])
            ->assertSessionHas('error');

        // Reassign A -> B preserving A's historical row.
        $this->actingAs($admin)
            ->post("/tasks/{$task->id}/assignments", ['assignee_ids' => [$empB->employee->id]])
            ->assertSessionHas('success');

        $origAssignment->refresh();
        $this->assertNull($origAssignment->active_flag);
        $this->assertNotNull($origAssignment->unassigned_at);
        $this->assertTrue($task->fresh()->isAssignedToEmployee($empB->employee->id));
        $this->assertDatabaseHas('audit_logs', ['event' => 'task.assignments_updated', 'auditable_id' => $task->id]);
    }

    public function test_employee_can_post_comment_on_assigned_task(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $project = Project::factory()->create(['created_by' => $admin->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'employee_id' => $employee->employee->id, 'added_by' => $admin->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $admin->id]);
        TaskAssignment::factory()->create(['task_id' => $task->id, 'employee_id' => $employee->employee->id, 'assigned_by' => $admin->id]);

        $this->actingAs($employee)
            ->post("/tasks/{$task->id}/comments", [
                'comment_type' => TaskCommentType::ProgressUpdate->value,
                'body' => 'Completed backend validation.',
            ])
            ->assertRedirect(route('tasks.show', $task));

        $this->assertDatabaseHas('task_comments', [
            'task_id' => $task->id,
            'author_user_id' => $employee->id,
            'comment_type' => TaskCommentType::ProgressUpdate->value,
        ]);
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
