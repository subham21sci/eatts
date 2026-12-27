<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\TaskTimeEventType;
use App\Models\Employee;
use App\Models\TaskTimeEvent;
use App\Models\TaskTimeSession;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TaskTimeTrackingSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_constraint_prevents_multiple_non_ended_timers_per_employee(): void
    {
        $employee = Employee::factory()->create();

        TaskTimeSession::factory()->paused()->create([
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);

        // Multiple stopped sessions (active_flag = null) must be allowed.
        TaskTimeSession::factory()->stopped()->create(['employee_id' => $employee->id]);
        TaskTimeSession::factory()->stopped()->create(['employee_id' => $employee->id]);

        $this->expectException(QueryException::class);

        TaskTimeSession::factory()->create([
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);
    }

    public function test_task_time_events_are_append_only_at_model_level(): void
    {
        $session = TaskTimeSession::factory()->create();

        $event = TaskTimeEvent::create([
            'task_time_session_id' => $session->id,
            'employee_id' => $session->employee_id,
            'task_id' => $session->task_id,
            'event_type' => TaskTimeEventType::Started,
            'occurred_at' => now('UTC'),
            'actor_user_id' => $session->employee->user_id,
            'created_at' => now('UTC'),
        ]);

        try {
            $event->update(['event_type' => TaskTimeEventType::Stopped]);
            $this->fail('Expected LogicException when updating a task time event.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $event->delete();
            $this->fail('Expected LogicException when deleting a task time event.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('task_time_events', ['id' => $event->id]);
    }

    public function test_foreign_keys_restrict_deleting_task_with_time_sessions(): void
    {
        $session = TaskTimeSession::factory()->stopped()->create();
        $task = $session->task;

        $this->expectException(QueryException::class);

        $task->delete();
    }

    public function test_roles_and_permissions_seeder_assigns_time_tracking_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = Role::findByName(RoleName::Admin->value);
        $manager = Role::findByName(RoleName::Manager->value);
        $employee = Role::findByName(RoleName::Employee->value);

        $this->assertTrue($admin->hasPermissionTo(PermissionName::TimeTrackingViewAny->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::TimeTrackingViewTeam->value));
        $this->assertFalse($manager->hasPermissionTo(PermissionName::TimeTrackingViewAny->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::TimeTrackingTrackOwn->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::TimeTrackingViewOwn->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::TimeTrackingViewTeam->value));
    }
}
