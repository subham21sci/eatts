<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Employees\DeactivateEmployeeAction;
use App\Enums\DailyReportStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuperAdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_active_super_admin_bypasses_permission_checks_even_without_pivot(): void
    {
        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole(Role::SUPER_ADMIN);

        // Even for a custom or newly-referenced dot-notation ability, active super_admin has full access.
        $this->assertTrue($superAdmin->can('roles.view'));
        $this->assertTrue($superAdmin->can('future_module.manage'));

        // Inactive user with super_admin role must NOT bypass Gate::before.
        $inactiveSuperAdmin = User::factory()->create(['is_active' => false]);
        $inactiveSuperAdmin->assignRole(Role::SUPER_ADMIN);
        $this->assertFalse($inactiveSuperAdmin->can('future_module.manage'));
    }

    public function test_gate_before_does_not_bypass_domain_invariants(): void
    {
        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole(Role::SUPER_ADMIN);
        $superAdminEmployee = Employee::factory()->create(['user_id' => $superAdmin->id]);
        $superAdmin->setRelation('employee', $superAdminEmployee);

        $otherEmployee = Employee::factory()->create();
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');
        $auditLog = AuditLog::create(['event' => 'test.event', 'created_at' => now('UTC')]);

        // No physical deletes.
        $this->assertFalse($superAdmin->can('delete', $otherEmployee));
        $this->assertFalse($superAdmin->can('delete', $superAdminRole));
        $this->assertFalse($superAdmin->can('delete', $auditLog));
        $this->assertFalse($superAdmin->can('update', $auditLog));
        $this->assertFalse($superAdmin->can('create', AuditLog::class));

        // Protected Super Admin role cannot be deactivated.
        $this->assertFalse($superAdmin->can('deactivate', $superAdminRole));

        // No self-approval on own daily work report.
        $ownReport = DailyWorkReport::factory()->create([
            'employee_id' => $superAdminEmployee->id,
            'status' => DailyReportStatus::Submitted,
        ]);
        $this->assertFalse($superAdmin->can('review', $ownReport));

        // No self-deactivation.
        $this->assertFalse($superAdmin->can('deactivate', $superAdminEmployee));
    }

    public function test_non_super_admin_cannot_deactivate_super_admin_account(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::Admin->value);
        Employee::factory()->create(['user_id' => $admin->id]);

        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole(Role::SUPER_ADMIN);
        $superAdminEmployee = Employee::factory()->create(['user_id' => $superAdmin->id]);

        $this->actingAs($admin)
            ->post("/employees/{$superAdminEmployee->id}/deactivate", ['reason' => 'Unauthorized attempt'])
            ->assertForbidden();

        $this->assertTrue($superAdmin->fresh()->is_active);
        $this->assertTrue($superAdminEmployee->fresh()->is_active);
    }

    public function test_last_active_super_admin_cannot_be_deactivated_even_by_action(): void
    {
        $onlySuperAdmin = User::factory()->create(['is_active' => true]);
        $onlySuperAdmin->assignRole(Role::SUPER_ADMIN);
        $employee = Employee::factory()->create(['user_id' => $onlySuperAdmin->id]);

        $otherActor = User::factory()->create(['is_active' => true]);
        $otherActor->assignRole(RoleName::Admin->value);

        $this->expectException(DomainException::class);
        app(DeactivateEmployeeAction::class)->handle($employee, $otherActor, 'Should fail');
    }

    public function test_inertia_shared_auth_props_exclude_inactive_roles_and_expose_role_labels(): void
    {
        $inactiveRole = Role::query()->create([
            'name' => 'deprecated_role',
            'display_name' => 'Deprecated Role',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole([Role::SUPER_ADMIN, RoleName::Employee->value, $inactiveRole->name]);
        Employee::factory()->create(['user_id' => $superAdmin->id]);

        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.isSuperAdmin', true)
                ->where('auth.user.roles', ['super_admin', 'employee'])
                ->where('auth.user.roleLabels', ['Super Admin', 'Employee'])
                ->has('auth.user.permissions', 53)
            );

        $this->assertTrue($superAdmin->can(PermissionName::RolesView->value));
    }
}
