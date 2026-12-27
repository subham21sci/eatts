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
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DynamicPermissionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_permission_listing_and_management_require_permissions(): void
    {
        $employee = $this->makeUser(RoleName::Employee->value);
        $admin = $this->makeUser(RoleName::Admin->value);
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $customPerm = $this->makeCustomPermission('payroll.view', 'View Payroll', 'payroll');

        foreach ([$employee, $admin] as $unauthorized) {
            $this->actingAs($unauthorized)->get('/access-control/permissions')->assertForbidden();
            $this->actingAs($unauthorized)->get('/access-control/permissions/create')->assertForbidden();
            $this->actingAs($unauthorized)->post('/access-control/permissions', [
                'name' => 'sneaky.view',
                'display_name' => 'Sneaky View',
            ])->assertForbidden();
            $this->actingAs($unauthorized)->get("/access-control/permissions/{$customPerm->id}")->assertForbidden();
            $this->actingAs($unauthorized)->get("/access-control/permissions/{$customPerm->id}/edit")->assertForbidden();
            $this->actingAs($unauthorized)->put("/access-control/permissions/{$customPerm->id}", [
                'display_name' => 'Hacked',
                'module' => 'payroll',
            ])->assertForbidden();
            $this->actingAs($unauthorized)->post("/access-control/permissions/{$customPerm->id}/deactivate")->assertForbidden();
        }

        $this->actingAs($superAdmin)
            ->get('/access-control/permissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/Permissions/Index')
                ->where('permissions.total', 54)
                ->where('canCreate', true)
                ->has('modules')
            );
    }

    public function test_super_admin_can_create_permission_with_derived_module_and_audit_log(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);

        $response = $this->actingAs($superAdmin)->post('/access-control/permissions', [
            'name' => 'Payroll.Export_Csv',
            'display_name' => 'Export Payroll CSV',
            'description' => 'Export monthly payroll data.',
        ]);

        $permission = Permission::query()->where('name', 'payroll.export_csv')->firstOrFail();

        $response->assertRedirect(route('access-control.permissions.show', $permission));
        $this->assertSame('web', $permission->guard_name);
        $this->assertSame('payroll', $permission->module);
        $this->assertTrue($permission->is_active);
        $this->assertFalse($permission->is_system);

        $log = AuditLog::query()
            ->where('event', 'permission.created')
            ->where('auditable_id', $permission->id)
            ->firstOrFail();
        $this->assertSame($superAdmin->id, $log->actor_user_id);
        $this->assertSame('payroll.export_csv', $log->new_values['name']);
    }

    public function test_duplicate_and_invalid_permission_names_are_rejected(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $this->makeCustomPermission('billing.view', 'View Billing', 'billing');

        $this->actingAs($superAdmin)
            ->post('/access-control/permissions', [
                'name' => 'billing.view',
                'display_name' => 'Duplicate Billing View',
            ])
            ->assertSessionHasErrors('name');

        foreach (['no_dot', 'invalid.action.extra', '1bad.name', 'bad.1name'] as $invalidName) {
            $this->actingAs($superAdmin)
                ->post('/access-control/permissions', [
                    'name' => $invalidName,
                    'display_name' => 'Invalid Permission',
                ])
                ->assertSessionHasErrors('name');
        }
    }

    public function test_permission_metadata_update_enforces_technical_name_and_guard_immutability(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $permission = $this->makeCustomPermission('inventory.manage', 'Manage Inventory', 'inventory');

        $this->actingAs($superAdmin)
            ->put("/access-control/permissions/{$permission->id}", [
                'name' => 'inventory.renamed',
                'display_name' => 'Should Fail',
                'module' => 'inventory',
            ])
            ->assertSessionHasErrors('name');

        $this->actingAs($superAdmin)
            ->put("/access-control/permissions/{$permission->id}", [
                'guard_name' => 'api',
                'display_name' => 'Should Fail',
                'module' => 'inventory',
            ])
            ->assertSessionHasErrors('guard_name');

        $this->actingAs($superAdmin)
            ->put("/access-control/permissions/{$permission->id}", [
                'display_name' => 'Manage Assets & Inventory',
                'module' => 'assets',
                'description' => 'Tracks office hardware assignments.',
            ])
            ->assertRedirect(route('access-control.permissions.show', $permission));

        $permission->refresh();
        $this->assertSame('inventory.manage', $permission->name);
        $this->assertSame('web', $permission->guard_name);
        $this->assertSame('Manage Assets & Inventory', $permission->display_name);
        $this->assertSame('assets', $permission->module);
        $this->assertSame('Tracks office hardware assignments.', $permission->description);

        $log = AuditLog::query()
            ->where('event', 'permission.updated')
            ->where('auditable_id', $permission->id)
            ->firstOrFail();
        $this->assertSame($superAdmin->id, $log->actor_user_id);
        $this->assertSame('inventory', $log->old_values['module']);
        $this->assertSame('assets', $log->new_values['module']);
    }

    public function test_permission_show_displays_roles_direct_users_and_inherited_users(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $permission = $this->makeCustomPermission('assets.view', 'View Assets', 'assets');

        $role = Role::query()->create([
            'name' => 'asset_viewer',
            'display_name' => 'Asset Viewer',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->givePermissionTo($permission);

        $roleUser = User::factory()->create(['is_active' => true]);
        $roleUser->assignRole($role);

        $directUser = User::factory()->create(['is_active' => true]);
        $directUser->givePermissionTo($permission);

        $this->actingAs($superAdmin)
            ->get("/access-control/permissions/{$permission->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/Permissions/Show')
                ->where('permission.name', 'assets.view')
                ->has('roles', 1)
                ->where('directUsersTotal', 1)
                ->where('inheritedUsersTotal', 1)
                ->where('directUsers.0.id', $directUser->id)
                ->where('inheritedUsers.0.id', $roleUser->id)
            );
    }

    public function test_permission_deactivation_preserves_assignments_blocks_access_and_reactivation_restores(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $permission = $this->makeCustomPermission('custom_mod.approve', 'Approve Custom', 'custom_mod');

        $role = Role::query()->create([
            'name' => 'custom_approver',
            'display_name' => 'Custom Approver',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->givePermissionTo($permission);

        $userViaRole = User::factory()->create(['is_active' => true]);
        $userViaRole->assignRole($role);

        $userDirect = User::factory()->create(['is_active' => true]);
        $userDirect->givePermissionTo($permission);

        $this->assertTrue($userViaRole->can($permission->name));
        $this->assertTrue($userDirect->can($permission->name));

        $this->actingAs($superAdmin)
            ->post("/access-control/permissions/{$permission->id}/deactivate")
            ->assertSessionHas('success');

        $permission->refresh();
        $this->assertFalse($permission->is_active);
        $this->assertTrue(DB::table('role_has_permissions')
            ->where('permission_id', $permission->id)
            ->where('role_id', $role->id)
            ->exists());
        $this->assertTrue(DB::table('model_has_permissions')
            ->where('permission_id', $permission->id)
            ->where('model_id', $userDirect->id)
            ->exists());

        $this->assertFalse(User::query()->findOrFail($userViaRole->id)->can($permission->name));
        $this->assertFalse(User::query()->findOrFail($userDirect->id)->can($permission->name));

        // Reactivate restores access immediately.
        $this->actingAs($superAdmin)
            ->post("/access-control/permissions/{$permission->id}/activate")
            ->assertSessionHas('success');

        $this->assertTrue(User::query()->findOrFail($userViaRole->id)->can($permission->name));
        $this->assertTrue(User::query()->findOrFail($userDirect->id)->can($permission->name));

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'permission.deactivated',
            'auditable_id' => $permission->id,
            'actor_user_id' => $superAdmin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'permission.reactivated',
            'auditable_id' => $permission->id,
            'actor_user_id' => $superAdmin->id,
        ]);
    }

    public function test_system_permissions_cannot_be_deactivated_or_edited_by_non_super_admin(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $systemPermission = Permission::findByName(PermissionName::EmployeesViewAny->value, 'web');

        $this->actingAs($superAdmin)
            ->post("/access-control/permissions/{$systemPermission->id}/deactivate")
            ->assertForbidden();
        $this->assertTrue($systemPermission->fresh()->is_active);

        $delegatedRole = Role::query()->create([
            'name' => 'perm_editor',
            'display_name' => 'Permission Editor',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $delegatedRole->givePermissionTo([
            PermissionName::PermissionsView->value,
            PermissionName::PermissionsEdit->value,
        ]);

        $delegatedUser = User::factory()->create(['is_active' => true]);
        $delegatedUser->assignRole($delegatedRole);

        $this->actingAs($delegatedUser)
            ->put("/access-control/permissions/{$systemPermission->id}", [
                'display_name' => 'Tampered',
                'module' => 'employees',
            ])
            ->assertForbidden();
    }

    private function makeUser(string $roleName): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($roleName);

        return $user;
    }

    private function makeCustomPermission(string $name, string $displayName, string $module): Permission
    {
        /** @var Permission $permission */
        $permission = Permission::query()->create([
            'name' => $name,
            'display_name' => $displayName,
            'module' => $module,
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);

        return $permission;
    }
}
