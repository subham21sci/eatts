<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_create_update_and_archive_project_with_audit_logs(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);

        $response = $this->actingAs($admin)->post('/projects', [
            'code' => 'eatts-v2',
            'name' => 'EATTS Platform V2',
            'client_name' => 'Internal Ops',
            'description' => 'Core platform upgrade',
            'status' => ProjectStatus::Active->value,
            'starts_on' => '2026-12-01',
            'due_on' => '2027-02-01',
        ]);

        $project = Project::where('code', 'EATTS-V2')->firstOrFail();
        $response->assertRedirect(route('projects.show', $project));
        $this->assertTrue($project->hasActiveMember($admin->employee->id));
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.created', 'auditable_id' => $project->id]);

        $this->actingAs($admin)
            ->put("/projects/{$project->id}", [
                'code' => 'EATTS-V2',
                'name' => 'EATTS Platform V2.1',
                'client_name' => 'Internal Ops',
                'description' => 'Updated scope',
                'status' => ProjectStatus::OnHold->value,
                'starts_on' => '2026-12-01',
                'due_on' => '2027-03-01',
            ])
            ->assertRedirect(route('projects.show', $project));

        $this->assertSame(ProjectStatus::OnHold, $project->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.updated', 'auditable_id' => $project->id]);

        $this->actingAs($admin)
            ->post("/projects/{$project->id}/archive")
            ->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame(ProjectStatus::Archived, $project->status);
        $this->assertNotNull($project->archived_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.archived', 'auditable_id' => $project->id]);

        // Empty project can be safely deleted by admin with an audit log entry.
        $this->actingAs($admin)
            ->delete("/projects/{$project->id}")
            ->assertRedirect(route('projects.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.deleted', 'auditable_id' => $project->id]);
    }

    public function test_manager_only_sees_assigned_or_created_projects_while_admin_sees_all(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);

        $unassignedProject = Project::factory()->create(['created_by' => $admin->id]);
        $assignedProject = Project::factory()->create(['created_by' => $admin->id]);
        ProjectMember::factory()->create([
            'project_id' => $assignedProject->id,
            'employee_id' => $manager->employee->id,
            'added_by' => $admin->id,
        ]);

        // Manager cannot view/edit unassigned project.
        $this->actingAs($manager)->get("/projects/{$unassignedProject->id}")->assertForbidden();
        $this->actingAs($manager)->get("/projects/{$unassignedProject->id}/edit")->assertForbidden();
        $this->actingAs($manager)->post("/projects/{$unassignedProject->id}/archive")->assertForbidden();

        // Manager sees only the assigned project in index.
        $this->actingAs($manager)
            ->get('/projects')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Index')
                ->where('projects.total', 1)
                ->where('projects.data.0.id', $assignedProject->id),
            );

        // Admin sees both projects.
        $this->actingAs($admin)
            ->get('/projects')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Projects/Index')
                ->where('projects.total', 2),
            );
    }

    public function test_employee_cannot_create_or_modify_projects(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $project = Project::factory()->create(['created_by' => $admin->id]);

        $this->actingAs($employee)->get('/projects/create')->assertForbidden();
        $this->actingAs($employee)->post('/projects', [
            'code' => 'HACK-1',
            'name' => 'Unauthorized',
            'status' => ProjectStatus::Active->value,
        ])->assertForbidden();
        $this->actingAs($employee)->get("/projects/{$project->id}")->assertForbidden();
    }

    public function test_project_member_management_and_option_a_blocks_removal_with_open_tasks(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $project = Project::factory()->create(['created_by' => $admin->id]);

        $this->actingAs($admin)
            ->post("/projects/{$project->id}/members", [
                'employee_id' => $employee->employee->id,
                'project_role' => ProjectMemberRole::Member->value,
            ])
            ->assertRedirect(route('projects.show', $project));

        $member = ProjectMember::where('project_id', $project->id)
            ->where('employee_id', $employee->employee->id)
            ->active()
            ->firstOrFail();

        $task = Task::factory()->create([
            'project_id' => $project->id,
            'status' => TaskStatus::InProgress,
            'created_by' => $admin->id,
        ]);
        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $admin->id,
        ]);

        // Option A: cannot remove while employee has an open task in this project.
        $this->actingAs($admin)
            ->delete("/projects/{$project->id}/members/{$member->id}")
            ->assertSessionHas('error');

        $this->assertNotNull($member->fresh()->active_flag);

        // Once task is completed, soft removal succeeds and preserves history row.
        $task->update(['status' => TaskStatus::Completed, 'completed_at' => now('UTC')]);

        $this->actingAs($admin)
            ->delete("/projects/{$project->id}/members/{$member->id}")
            ->assertSessionHas('success');

        $member->refresh();
        $this->assertNull($member->active_flag);
        $this->assertNotNull($member->removed_at);
        $this->assertDatabaseHas('project_members', ['id' => $member->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.member_removed', 'auditable_id' => $project->id]);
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
