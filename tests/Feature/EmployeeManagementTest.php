<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_create_employee_with_role_and_audit_log(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $department = Department::factory()->create();
        $manager = $this->makeUserWithEmployee(RoleName::Manager);

        $response = $this->actingAs($admin)->post('/employees', [
            'name' => 'Asha Verma',
            'email' => 'ASHA@example.com',
            'password' => 'StrongPass123!',
            'role' => RoleName::Employee->value,
            'employee_code' => 'emp-0100',
            'department_id' => $department->id,
            'manager_id' => $manager->employee->id,
            'job_title' => 'Backend Engineer',
            'default_work_mode' => 'remote',
            'joined_on' => '2026-03-01',
        ]);

        $created = Employee::where('employee_code', 'EMP-0100')->firstOrFail();
        $response->assertRedirect(route('employees.show', $created));

        $this->assertSame('asha@example.com', $created->user->email);
        $this->assertTrue($created->user->hasRole(RoleName::Employee->value));
        $this->assertSame($department->id, $created->department_id);
        $this->assertSame($manager->employee->id, $created->manager_id);

        $audit = AuditLog::where('event', 'employee.created')
            ->where('auditable_id', $created->id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertStringNotContainsString('StrongPass123!', json_encode($audit->new_values));
    }

    public function test_duplicate_email_or_employee_code_is_rejected(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $existing = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($admin)
            ->post('/employees', [
                'name' => 'Duplicate User',
                'email' => $existing->email,
                'password' => 'StrongPass123!',
                'role' => RoleName::Employee->value,
                'employee_code' => $existing->employee->employee_code,
                'default_work_mode' => 'office',
            ])
            ->assertSessionHasErrors(['email', 'employee_code']);
    }

    public function test_admin_can_update_employee_without_overwriting_multiple_roles(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $target = $this->makeUserWithEmployee(RoleName::Employee);
        $target->assignRole(RoleName::Manager->value);

        $this->actingAs($admin)
            ->put("/employees/{$target->employee->id}", [
                'name' => 'Promoted Name',
                'email' => $target->email,
                'role' => RoleName::Admin->value, // Ignored: roles are managed via User Access.
                'employee_code' => $target->employee->employee_code,
                'department_id' => $target->employee->department_id,
                'manager_id' => null,
                'job_title' => 'Tech Lead',
                'default_work_mode' => 'office',
                'joined_on' => '2026-01-10',
            ])
            ->assertRedirect(route('employees.show', $target->employee));

        $target->refresh();
        $this->assertSame('Promoted Name', $target->name);
        $this->assertTrue($target->hasRole(RoleName::Employee->value));
        $this->assertTrue($target->hasRole(RoleName::Manager->value));
        $this->assertFalse($target->hasRole(RoleName::Admin->value));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.updated',
            'auditable_id' => $target->employee->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'employee.role_changed',
            'auditable_id' => $target->employee->id,
        ]);
    }

    public function test_employee_cannot_be_assigned_as_own_manager(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $target = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($admin)
            ->put("/employees/{$target->employee->id}", [
                'name' => $target->name,
                'email' => $target->email,
                'role' => RoleName::Employee->value,
                'employee_code' => $target->employee->employee_code,
                'manager_id' => $target->employee->id,
                'default_work_mode' => 'office',
            ])
            ->assertSessionHasErrors('manager_id');
    }

    public function test_admin_can_deactivate_employee_without_deleting_record(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $target = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($admin)
            ->post("/employees/{$target->employee->id}/deactivate", [
                'reason' => 'Resigned',
            ])
            ->assertRedirect(route('employees.show', $target->employee));

        $target->refresh();
        $target->employee->refresh();

        $this->assertFalse($target->is_active);
        $this->assertNotNull($target->deactivated_at);
        $this->assertFalse($target->employee->is_active);
        $this->assertNotNull($target->employee->deactivated_at);
        $this->assertDatabaseHas('employees', ['id' => $target->employee->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.deactivated',
            'auditable_id' => $target->employee->id,
        ]);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);

        $this->actingAs($admin)
            ->post("/employees/{$admin->employee->id}/deactivate")
            ->assertForbidden();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_manager_only_sees_self_and_direct_reports(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $directReport = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $other = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($manager)
            ->get('/employees')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employees/Index')
                ->where('employees.total', 2)
                ->where('canCreate', false),
            );

        $this->actingAs($manager)->get("/employees/{$directReport->employee->id}")->assertOk();
        $this->actingAs($manager)->get("/employees/{$other->employee->id}")->assertForbidden();
    }

    public function test_employee_delete_route_does_not_exist(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $target = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($admin)
            ->delete("/employees/{$target->employee->id}")
            ->assertStatus(405);
    }

    private function makeUserWithEmployee(RoleName $role, ?Employee $manager = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'manager_id' => $manager?->id,
        ]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
