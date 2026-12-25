<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceEventSource;
use App\Enums\AttendanceEventType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AttendanceSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_constraint_prevents_duplicate_active_attendance_session(): void
    {
        $employee = Employee::factory()->create();

        AttendanceSession::factory()->create([
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);

        // Multiple closed sessions (active_flag = null) must be allowed.
        AttendanceSession::factory()->clockedOut()->create(['employee_id' => $employee->id]);
        AttendanceSession::factory()->clockedOut()->create(['employee_id' => $employee->id]);

        $this->expectException(QueryException::class);

        AttendanceSession::factory()->create([
            'employee_id' => $employee->id,
            'active_flag' => 1,
        ]);
    }

    public function test_unique_constraint_prevents_duplicate_active_break_per_session(): void
    {
        $session = AttendanceSession::factory()->onBreak()->create();

        BreakSession::factory()->create([
            'attendance_session_id' => $session->id,
            'employee_id' => $session->employee_id,
            'active_flag' => 1,
        ]);

        // Multiple ended breaks (active_flag = null) must be allowed.
        BreakSession::factory()->ended()->create([
            'attendance_session_id' => $session->id,
            'employee_id' => $session->employee_id,
        ]);
        BreakSession::factory()->ended()->create([
            'attendance_session_id' => $session->id,
            'employee_id' => $session->employee_id,
        ]);

        $this->expectException(QueryException::class);

        BreakSession::factory()->create([
            'attendance_session_id' => $session->id,
            'employee_id' => $session->employee_id,
            'active_flag' => 1,
        ]);
    }

    public function test_attendance_events_are_append_only_at_model_level(): void
    {
        $session = AttendanceSession::factory()->create();

        $event = AttendanceEvent::create([
            'attendance_session_id' => $session->id,
            'employee_id' => $session->employee_id,
            'event_type' => AttendanceEventType::ClockIn,
            'source' => AttendanceEventSource::Employee,
            'occurred_at' => now('UTC'),
            'actor_user_id' => $session->employee->user_id,
            'created_at' => now('UTC'),
        ]);

        try {
            $event->update(['source' => AttendanceEventSource::System]);
            $this->fail('Expected LogicException when updating an attendance event.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $event->delete();
            $this->fail('Expected LogicException when deleting an attendance event.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('attendance_events', ['id' => $event->id]);
    }

    public function test_foreign_keys_restrict_deleting_employee_with_attendance_history(): void
    {
        $session = AttendanceSession::factory()->clockedOut()->create();
        $employee = $session->employee;

        $this->expectException(QueryException::class);

        $employee->delete();
    }

    public function test_roles_and_permissions_seeder_assigns_attendance_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = Role::findByName(RoleName::Admin->value);
        $manager = Role::findByName(RoleName::Manager->value);
        $employee = Role::findByName(RoleName::Employee->value);

        $this->assertTrue($admin->hasPermissionTo(PermissionName::AttendanceViewAny->value));
        $this->assertTrue($admin->hasPermissionTo(PermissionName::AttendanceCorrectionsReviewAny->value));

        $this->assertTrue($manager->hasPermissionTo(PermissionName::AttendanceTrackOwn->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::AttendanceViewTeam->value));
        $this->assertTrue($manager->hasPermissionTo(PermissionName::AttendanceCorrectionsReviewTeam->value));
        $this->assertFalse($manager->hasPermissionTo(PermissionName::AttendanceViewAny->value));
        $this->assertFalse($manager->hasPermissionTo(PermissionName::AttendanceCorrectionsReviewAny->value));

        $this->assertTrue($employee->hasPermissionTo(PermissionName::AttendanceTrackOwn->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::AttendanceViewOwn->value));
        $this->assertTrue($employee->hasPermissionTo(PermissionName::AttendanceCorrectionsRequest->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::AttendanceViewTeam->value));
        $this->assertFalse($employee->hasPermissionTo(PermissionName::AttendanceCorrectionsReviewTeam->value));
    }
}
