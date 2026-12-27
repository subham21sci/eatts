<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Rbac\SyncRolePermissionsAction;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class DynamicRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_role_listing_and_management_require_permissions(): void
    {
        $employee = $this->makeUser(RoleName::Employee->value);
        $admin = $this->makeUser(RoleName::Admin->value);
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $customRole = $this->makeCustomRole('qa_reviewer', 'QA Reviewer');

        foreach ([$employee, $admin] as $unauthorized) {
            $this->actingAs($unauthorized)->get('/access-control/roles')->assertForbidden();
            $this->actingAs($unauthorized)->get('/access-control/roles/create')->assertForbidden();
            $this->actingAs($unauthorized)->post('/access-control/roles', [
                'name' => 'sneaky_role',
                'display_name' => 'Sneaky Role',
            ])->assertForbidden();
            $this->actingAs($unauthorized)->get("/access-control/roles/{$customRole->id}")->assertForbidden();
            $this->actingAs($unauthorized)->get("/access-control/roles/{$customRole->id}/edit")->assertForbidden();
            $this->actingAs($unauthorized)->put("/access-control/roles/{$customRole->id}", [
                'display_name' => 'Hacked',
            ])->assertForbidden();
            $this->actingAs($unauthorized)->put("/access-control/roles/{$customRole->id}/permissions", [
                'permission_ids' => [],
            ])->assertForbidden();
            $this->actingAs($unauthorized)->post("/access-control/roles/{$customRole->id}/deactivate")->assertForbidden();
        }

        $this->actingAs($superAdmin)
            ->get('/access-control/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/Roles/Index')
                ->has('roles.data', 5)
                ->where('canCreate', true)
            );
    }

    public function test_super_admin_can_create_role_and_audit_log_is_recorded(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);

        $response = $this->actingAs($superAdmin)->post('/access-control/roles', [
            'name' => 'HR_Coordinator',
            'display_name' => 'HR Coordinator',
            'description' => 'Handles onboarding and attendance review.',
        ]);

        $role = Role::query()->where('name', 'hr_coordinator')->firstOrFail();

        $response->assertRedirect(route('access-control.roles.show', $role));
        $this->assertSame('web', $role->guard_name);
        $this->assertSame('HR Coordinator', $role->display_name);
        $this->assertTrue($role->is_active);
        $this->assertFalse($role->is_system);

        $log = AuditLog::query()
            ->where('event', 'role.created')
            ->where('auditable_id', $role->id)
            ->firstOrFail();
        $this->assertSame($superAdmin->id, $log->actor_user_id);
        $this->assertSame('hr_coordinator', $log->new_values['name']);
    }

    public function test_duplicate_and_reserved_role_names_are_rejected(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $this->makeCustomRole('qa_lead', 'QA Lead');

        $this->actingAs($superAdmin)
            ->post('/access-control/roles', [
                'name' => 'qa_lead',
                'display_name' => 'Duplicate QA Lead',
            ])
            ->assertSessionHasErrors('name');

        foreach (Role::SYSTEM_ROLES as $reserved) {
            $this->actingAs($superAdmin)
                ->post('/access-control/roles', [
                    'name' => $reserved,
                    'display_name' => 'Attempted Reserved',
                ])
                ->assertSessionHasErrors('name');
        }
    }

    public function test_role_metadata_update_enforces_technical_name_and_guard_immutability(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = $this->makeCustomRole('project_auditor', 'Project Auditor');

        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}", [
                'name' => 'renamed_auditor',
                'display_name' => 'Should Fail',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}", [
                'guard_name' => 'api',
                'display_name' => 'Should Fail',
            ])
            ->assertSessionHasErrors('guard_name');

        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}", [
                'display_name' => 'Senior Project Auditor',
                'description' => 'Read-only oversight of projects and tasks.',
            ])
            ->assertRedirect(route('access-control.roles.show', $role));

        $role->refresh();
        $this->assertSame('project_auditor', $role->name);
        $this->assertSame('web', $role->guard_name);
        $this->assertSame('Senior Project Auditor', $role->display_name);
        $this->assertSame('Read-only oversight of projects and tasks.', $role->description);

        $log = AuditLog::query()
            ->where('event', 'role.updated')
            ->where('auditable_id', $role->id)
            ->firstOrFail();
        $this->assertSame($superAdmin->id, $log->actor_user_id);
        $this->assertSame('Project Auditor', $log->old_values['display_name']);
        $this->assertSame('Senior Project Auditor', $log->new_values['display_name']);
    }

    public function test_role_show_groups_permissions_dynamically_and_supports_assign_and_remove(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = $this->makeCustomRole('ops_analyst', 'Operations Analyst');
        $otherRole = $this->makeCustomRole('other_role', 'Other Role');

        $permViewReports = Permission::findByName(PermissionName::ReportsViewAny->value, 'web');
        $permExport = Permission::findByName(PermissionName::ReportsExport->value, 'web');
        $otherRole->givePermissionTo($permExport);

        $this->actingAs($superAdmin)
            ->get("/access-control/roles/{$role->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/Roles/Show')
                ->where('role.name', 'ops_analyst')
                ->has('permissionModules')
            );

        // Assign two permissions.
        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}/permissions", [
                'permission_ids' => [$permViewReports->id, $permExport->id],
            ])
            ->assertSessionHas('success');

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo(PermissionName::ReportsViewAny->value));
        $this->assertTrue($role->hasPermissionTo(PermissionName::ReportsExport->value));

        // Remove one permission without affecting otherRole.
        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}/permissions", [
                'permission_ids' => [$permViewReports->id],
            ])
            ->assertSessionHas('success');

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo(PermissionName::ReportsViewAny->value));
        $this->assertFalse($role->hasPermissionTo(PermissionName::ReportsExport->value));
        $this->assertTrue($otherRole->fresh()->hasPermissionTo(PermissionName::ReportsExport->value));

        $logs = AuditLog::query()
            ->where('event', 'role.permissions_updated')
            ->where('auditable_id', $role->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $logs);
        $this->assertEqualsCanonicalizing(
            [PermissionName::ReportsViewAny->value, PermissionName::ReportsExport->value],
            $logs[0]->new_values['added'],
        );
        $this->assertSame([PermissionName::ReportsExport->value], $logs[1]->new_values['removed']);
    }

    public function test_inactive_permission_cannot_be_newly_assigned_to_a_role(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = $this->makeCustomRole('limited_role', 'Limited Role');
        $inactivePermission = Permission::query()->create([
            'name' => 'legacy.archive_view',
            'display_name' => 'Legacy Archive View',
            'module' => 'legacy',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $this->actingAs($superAdmin)
            ->put("/access-control/roles/{$role->id}/permissions", [
                'permission_ids' => [$inactivePermission->id],
            ])
            ->assertSessionHas('error');

        $this->assertFalse($role->fresh()->permissions()->whereKey($inactivePermission->id)->exists());
    }

    public function test_role_deactivation_preserves_assignments_removes_access_and_reactivation_restores_it(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = $this->makeCustomRole('temp_auditor', 'Temporary Auditor');
        $role->givePermissionTo(PermissionName::AuditLogsView->value);

        $member = User::factory()->create(['is_active' => true]);
        $member->assignRole($role);

        $this->assertTrue($member->can(PermissionName::AuditLogsView->value));

        $this->actingAs($superAdmin)
            ->post("/access-control/roles/{$role->id}/deactivate")
            ->assertSessionHas('success');

        $role->refresh();
        $this->assertFalse($role->is_active);
        $this->assertTrue(DB::table('model_has_roles')
            ->where('role_id', $role->id)
            ->where('model_id', $member->id)
            ->exists());

        $freshMember = User::query()->findOrFail($member->id);
        $this->assertFalse($freshMember->hasRole('temp_auditor'));
        $this->assertFalse($freshMember->can(PermissionName::AuditLogsView->value));

        // Reactivate restores effective access.
        $this->actingAs($superAdmin)
            ->post("/access-control/roles/{$role->id}/activate")
            ->assertSessionHas('success');

        $reactivatedMember = User::query()->findOrFail($member->id);
        $this->assertTrue($reactivatedMember->hasRole('temp_auditor'));
        $this->assertTrue($reactivatedMember->can(PermissionName::AuditLogsView->value));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'role.deactivated',
            'auditable_id' => $role->id,
            'actor_user_id' => $superAdmin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'role.reactivated',
            'auditable_id' => $role->id,
            'actor_user_id' => $superAdmin->id,
        ]);
    }

    public function test_super_admin_and_system_roles_cannot_be_deactivated_or_stripped_of_permissions(): void
    {
        $superAdminUser = $this->makeUser(Role::SUPER_ADMIN);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');
        $adminRole = Role::findByName(RoleName::Admin->value, 'web');

        $this->actingAs($superAdminUser)
            ->post("/access-control/roles/{$superAdminRole->id}/deactivate")
            ->assertForbidden();
        $this->assertTrue($superAdminRole->fresh()->is_active);

        $this->actingAs($superAdminUser)
            ->post("/access-control/roles/{$adminRole->id}/deactivate")
            ->assertForbidden();
        $this->assertTrue($adminRole->fresh()->is_active);

        $this->actingAs($superAdminUser)
            ->put("/access-control/roles/{$superAdminRole->id}/permissions", [
                'permission_ids' => [],
            ])
            ->assertSessionHas('error');
        $this->assertSame(53, $superAdminRole->fresh()->permissions()->count());

        // Non-Super-Admin with roles.edit cannot modify system role or assign RBAC permissions.
        $delegatedRole = $this->makeCustomRole('delegated_role_editor', 'Delegated Role Editor');
        $delegatedRole->givePermissionTo([
            PermissionName::RolesView->value,
            PermissionName::RolesEdit->value,
            PermissionName::DepartmentsView->value,
        ]);
        $delegatedUser = User::factory()->create(['is_active' => true]);
        $delegatedUser->assignRole($delegatedRole);

        $targetCustomRole = $this->makeCustomRole('target_custom', 'Target Custom');
        $rbacPerm = Permission::findByName(PermissionName::RolesCreate->value, 'web');
        $unheldPerm = Permission::findByName(PermissionName::EmployeesDeactivate->value, 'web');

        $this->actingAs($delegatedUser)
            ->put("/access-control/roles/{$adminRole->id}", ['display_name' => 'Hijacked'])
            ->assertForbidden();

        $this->actingAs($delegatedUser)
            ->put("/access-control/roles/{$targetCustomRole->id}/permissions", [
                'permission_ids' => [$rbacPerm->id],
            ])
            ->assertSessionHas('error');

        $this->actingAs($delegatedUser)
            ->put("/access-control/roles/{$targetCustomRole->id}/permissions", [
                'permission_ids' => [$unheldPerm->id],
            ])
            ->assertSessionHas('error');
    }

    public function test_role_permission_sync_rolls_back_on_transaction_failure(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = $this->makeCustomRole('tx_role', 'Transaction Role');
        $existingPerm = Permission::findByName(PermissionName::DashboardView->value, 'web');
        $newPerm = Permission::findByName(PermissionName::DepartmentsView->value, 'web');
        $role->givePermissionTo($existingPerm);

        $failingLogger = $this->createMock(AuditLogger::class);
        $failingLogger->method('log')->willThrowException(new RuntimeException('Simulated audit failure'));

        $action = new SyncRolePermissionsAction($failingLogger);

        try {
            $action->handle($role, [$newPerm->id], $superAdmin);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // Expected.
        }

        $role->refresh();
        $this->assertTrue($role->hasPermissionTo(PermissionName::DashboardView->value));
        $this->assertFalse($role->hasPermissionTo(PermissionName::DepartmentsView->value));
    }

    public function test_role_action_throws_domain_exception_when_trying_to_remove_super_admin_permission(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        $this->expectException(DomainException::class);
        app(SyncRolePermissionsAction::class)->handle($superAdminRole, [], $superAdmin);
    }

    private function makeUser(string $roleName): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($roleName);

        return $user;
    }

    private function makeCustomRole(string $name, string $displayName): Role
    {
        /** @var Role $role */
        $role = Role::query()->create([
            'name' => $name,
            'display_name' => $displayName,
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);

        return $role;
    }
}
