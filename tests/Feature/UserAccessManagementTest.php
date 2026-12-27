<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserAccessManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_user_access_routes_require_user_access_permissions(): void
    {
        $employee = $this->makeUser(RoleName::Employee->value);
        $admin = $this->makeUser(RoleName::Admin->value);
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $target = $this->makeUser(RoleName::Employee->value);

        foreach ([$employee, $admin] as $unauthorized) {
            $this->actingAs($unauthorized)->get('/access-control/users')->assertForbidden();
            $this->actingAs($unauthorized)->get("/access-control/users/{$target->id}")->assertForbidden();
            $this->actingAs($unauthorized)->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [],
            ])->assertForbidden();
            $this->actingAs($unauthorized)->put("/access-control/users/{$target->id}/permissions", [
                'permission_ids' => [],
            ])->assertForbidden();
        }

        $this->actingAs($superAdmin)
            ->get('/access-control/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/UserAccess/Index')
                ->where('users.total', 4)
            );
    }

    public function test_assign_multiple_roles_remove_one_and_preserve_audit_history(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $target = User::factory()->create(['is_active' => true]);

        $employeeRole = Role::findByName(RoleName::Employee->value, 'web');
        $managerRole = Role::findByName(RoleName::Manager->value, 'web');

        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [$employeeRole->id, $managerRole->id],
            ])
            ->assertSessionHas('success');

        $freshTarget = User::query()->findOrFail($target->id);
        $this->assertTrue($freshTarget->hasRole(RoleName::Employee->value));
        $this->assertTrue($freshTarget->hasRole(RoleName::Manager->value));

        // Remove manager, keep employee.
        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [$employeeRole->id],
            ])
            ->assertSessionHas('success');

        $freshTarget = User::query()->findOrFail($target->id);
        $this->assertTrue($freshTarget->hasRole(RoleName::Employee->value));
        $this->assertFalse($freshTarget->hasRole(RoleName::Manager->value));

        $logs = AuditLog::query()
            ->where('event', 'user_access.roles_updated')
            ->where('auditable_id', $target->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertEqualsCanonicalizing(['employee', 'manager'], $logs[0]->new_values['added']);
        $this->assertSame(['manager'], $logs[1]->new_values['removed']);
    }

    public function test_direct_permissions_are_additive_and_revoking_keeps_inherited_access(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $target = $this->makeUser(RoleName::Employee->value);

        $inheritedPerm = Permission::findByName(PermissionName::DashboardView->value, 'web');
        $extraPerm = Permission::findByName(PermissionName::AuditLogsView->value, 'web');

        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/permissions", [
                'permission_ids' => [$inheritedPerm->id, $extraPerm->id],
            ])
            ->assertSessionHas('success');

        $freshTarget = User::query()->findOrFail($target->id);
        $this->assertTrue($freshTarget->hasDirectPermission(PermissionName::AuditLogsView->value));
        $this->assertTrue($freshTarget->can(PermissionName::AuditLogsView->value));

        // Verify Show page distinguishes inherited and direct sources.
        $this->actingAs($superAdmin)
            ->get("/access-control/users/{$target->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/UserAccess/Show')
                ->where('targetUser.id', $target->id)
                ->has('effectivePermissions')
                ->has('accessHistory', 1)
            );

        // Revoke both direct grants; inherited DashboardView MUST remain active!
        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/permissions", [
                'permission_ids' => [],
            ])
            ->assertSessionHas('success');

        $freshTarget = User::query()->findOrFail($target->id);
        $this->assertFalse($freshTarget->hasDirectPermission(PermissionName::AuditLogsView->value));
        $this->assertFalse($freshTarget->can(PermissionName::AuditLogsView->value));
        $this->assertFalse($freshTarget->hasDirectPermission(PermissionName::DashboardView->value));
        $this->assertTrue($freshTarget->can(PermissionName::DashboardView->value));
    }

    public function test_inactive_role_and_inactive_permission_cannot_be_newly_assigned_to_user(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $target = User::factory()->create(['is_active' => true]);

        $inactiveRole = Role::query()->create([
            'name' => 'retired_role',
            'display_name' => 'Retired Role',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $inactivePerm = Permission::query()->create([
            'name' => 'retired.view',
            'display_name' => 'Retired View',
            'module' => 'retired',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [$inactiveRole->id],
            ])
            ->assertSessionHas('error');

        $this->actingAs($superAdmin)
            ->put("/access-control/users/{$target->id}/permissions", [
                'permission_ids' => [$inactivePerm->id],
            ])
            ->assertSessionHas('error');

        $this->assertCount(0, $target->fresh()->roles);
        $this->assertCount(0, $target->fresh()->permissions);
    }

    public function test_last_active_super_admin_cannot_have_super_admin_role_removed(): void
    {
        $onlySuperAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $employeeRole = Role::findByName(RoleName::Employee->value, 'web');
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        $this->actingAs($onlySuperAdmin)
            ->put("/access-control/users/{$onlySuperAdmin->id}/roles", [
                'role_ids' => [$employeeRole->id],
            ])
            ->assertSessionHas('error');

        $this->assertTrue($onlySuperAdmin->fresh()->isSuperAdmin());

        // When a second active Super Admin exists, removing from the first succeeds.
        $secondSuperAdmin = $this->makeUser(Role::SUPER_ADMIN);

        $this->actingAs($secondSuperAdmin)
            ->put("/access-control/users/{$onlySuperAdmin->id}/roles", [
                'role_ids' => [$employeeRole->id],
            ])
            ->assertSessionHas('success');

        $this->assertFalse($onlySuperAdmin->fresh()->isSuperAdmin());
        $this->assertTrue($secondSuperAdmin->fresh()->roles()->whereKey($superAdminRole->id)->exists());
    }

    public function test_non_super_admin_cannot_assign_super_admin_or_unheld_permissions(): void
    {
        $delegatedRole = Role::query()->create([
            'name' => 'access_clerk',
            'display_name' => 'Access Clerk',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $delegatedRole->givePermissionTo([
            PermissionName::UserAccessView->value,
            PermissionName::UserAccessManage->value,
            PermissionName::DepartmentsView->value,
        ]);

        $clerk = User::factory()->create(['is_active' => true]);
        $clerk->assignRole($delegatedRole);

        $target = User::factory()->create(['is_active' => true]);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');
        $adminRole = Role::findByName(RoleName::Admin->value, 'web');
        $rbacPerm = Permission::findByName(PermissionName::RolesCreate->value, 'web');

        $this->actingAs($clerk)
            ->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [$superAdminRole->id],
            ])
            ->assertSessionHas('error');

        $this->actingAs($clerk)
            ->put("/access-control/users/{$target->id}/roles", [
                'role_ids' => [$adminRole->id],
            ])
            ->assertSessionHas('error');

        $this->actingAs($clerk)
            ->put("/access-control/users/{$target->id}/permissions", [
                'permission_ids' => [$rbacPerm->id],
            ])
            ->assertSessionHas('error');

        $this->assertCount(0, $target->fresh()->roles);
        $this->assertCount(0, $target->fresh()->permissions);
    }

    private function makeUser(string $roleName): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($roleName);

        return $user;
    }
}
