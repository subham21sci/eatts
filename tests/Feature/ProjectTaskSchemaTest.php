<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\TaskStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskStatusHistory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProjectTaskSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_constraint_prevents_duplicate_active_project_membership(): void
    {
        $project = Project::factory()->create();
        $employee = Employee::factory()->create();

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);

        // Historical removed membership rows must be allowed.
        ProjectMember::factory()->removed()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->id,
        ]);

        $this->expectException(QueryException::class);

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);
    }

    public function test_unique_constraint_prevents_duplicate_active_task_assignment(): void
    {
        $task = Task::factory()->create();
        $employee = Employee::factory()->create();

        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);

        // Historical unassigned rows must be allowed.
        TaskAssignment::factory()->unassigned()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->id,
        ]);

        $this->expectException(QueryException::class);

        TaskAssignment::factory()->create([
            'task_id' => $task->id,
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);
    }

    public function test_task_status_history_is_append_only_at_model_level(): void
    {
        $task = Task::factory()->create();

        $history = TaskStatusHistory::create([
            'task_id' => $task->id,
            'from_status' => null,
            'to_status' => TaskStatus::Todo,
            'changed_by' => $task->created_by,
            'note' => 'Initial creation',
            'changed_at' => now('UTC'),
            'created_at' => now('UTC'),
        ]);

        try {
            $history->update(['note' => 'Tampered']);
            $this->fail('Expected LogicException when updating task status history.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $history->delete();
            $this->fail('Expected LogicException when deleting task status history.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('task_status_histories', ['id' => $history->id]);
    }

    public function test_foreign_keys_restrict_deleting_project_with_tasks(): void
    {
        $task = Task::factory()->create();
        $project = $task->project;

        $this->expectException(QueryException::class);

        $project->delete();
    }

    public function test_roles_and_permissions_seeder_enforces_manager_scoped_project_access(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = Role::findByName(RoleName::Admin->value);
        $manager = Role::findByName(RoleName::Manager->value);
        $employee = Role::findByName(RoleName::Employee->value);

        $this->assertTrue($admin->hasPermissionTo(PermissionName::ProjectsViewAny->value));
        $this->assertTrue($admin->hasPermissionTo(PermissionName::TasksViewAny->value));

        // Managers only view/manage projects assigned to or created by them.
        $this->assertFalse($manager->hasPermissionTo(PermissionName::ProjectsViewAny->value));
        $this->assertFalse($manager->hasPermissionTo(PermissionName::TasksViewAny->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::ProjectsViewAssigned->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::ProjectsManageMembers->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::TasksAssign->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::TasksReopen->value));

        // Employees have read/status/comment access only on authorized tasks.
        $this->assertTrue($employee->hasPermissionTo(PermissionName::ProjectsViewAssigned->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::TasksViewAssigned->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::TasksUpdateOwnStatus->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::TasksComment->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::ProjectsCreate->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::TasksCreate->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::TasksAssign->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::TasksReopen->value));
    }
}
