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
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_policy_matrix(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $directReport = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $otherEmployee = $this->makeUserWithEmployee(RoleName::Employee);

        // Admin
        $this->assertTrue($admin->can('viewAny', Employee::class));
        $this->assertTrue($admin->can('create', Employee::class));
        $this->assertTrue($admin->can('view', $otherEmployee->employee));
        $this->assertTrue($admin->can('update', $otherEmployee->employee));
        $this->assertTrue($admin->can('deactivate', $otherEmployee->employee));
        $this->assertFalse($admin->can('deactivate', $admin->employee));
        $this->assertFalse($admin->can('delete', $otherEmployee->employee));

        // Manager
        $this->assertTrue($manager->can('viewAny', Employee::class));
        $this->assertFalse($manager->can('create', Employee::class));
        $this->assertTrue($manager->can('view', $manager->employee));
        $this->assertTrue($manager->can('view', $directReport->employee));
        $this->assertFalse($manager->can('view', $otherEmployee->employee));
        $this->assertFalse($manager->can('update', $directReport->employee));
        $this->assertFalse($manager->can('deactivate', $directReport->employee));
        $this->assertFalse($manager->can('delete', $directReport->employee));

        // Employee
        $this->assertFalse($directReport->can('viewAny', Employee::class));
        $this->assertFalse($directReport->can('create', Employee::class));
        $this->assertTrue($directReport->can('view', $directReport->employee));
        $this->assertFalse($directReport->can('view', $otherEmployee->employee));
        $this->assertFalse($directReport->can('update', $directReport->employee));
        $this->assertFalse($directReport->can('deactivate', $otherEmployee->employee));
        $this->assertFalse($directReport->can('delete', $directReport->employee));
    }

    public function test_department_and_audit_log_policies(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $department = Department::factory()->create();

        $this->assertTrue($admin->can('create', Department::class));
        $this->assertTrue($admin->can('update', $department));
        $this->assertFalse($admin->can('delete', $department));
        $this->assertTrue($manager->can('viewAny', Department::class));
        $this->assertFalse($manager->can('create', Department::class));
        $this->assertTrue($employee->can('view', $department));
        $this->assertFalse($employee->can('update', $department));

        $auditLog = AuditLog::create([
            'event' => 'test.event',
            'created_at' => now('UTC'),
        ]);

        $this->assertTrue($admin->can('viewAny', AuditLog::class));
        $this->assertTrue($admin->can('view', $auditLog));
        $this->assertFalse($admin->can('update', $auditLog));
        $this->assertFalse($admin->can('delete', $auditLog));
        $this->assertFalse($manager->can('viewAny', AuditLog::class));
        $this->assertFalse($employee->can('viewAny', AuditLog::class));
    }

    public function test_http_endpoints_enforce_role_boundaries(): void
    {
        $employee = $this->makeUserWithEmployee(RoleName::Employee);
        $otherEmployee = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employee)->get('/employees')->assertForbidden();
        $this->actingAs($employee)->get('/employees/create')->assertForbidden();
        $this->actingAs($employee)->get("/employees/{$otherEmployee->employee->id}")->assertForbidden();
        $this->actingAs($employee)->get("/employees/{$employee->employee->id}")->assertOk();
        $this->actingAs($employee)->get('/audit-logs')->assertForbidden();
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
