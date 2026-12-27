<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Rbac\SyncUserRolesAction;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Rbac\SuperAdminGuard;
use Database\Seeders\RolesAndPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AccessHistoryAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_access_history_requires_permission_and_filters_to_rbac_events_only(): void
    {
        $employee = $this->makeUser(RoleName::Employee->value);
        $manager = $this->makeUser(RoleName::Manager->value);
        $admin = $this->makeUser(RoleName::Admin->value);
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);

        foreach ([$employee, $manager, $admin] as $unauthorized) {
            $this->actingAs($unauthorized)->get('/access-control/history')->assertForbidden();
        }

        $logger = app(AuditLogger::class);
        $role = Role::findByName(RoleName::Employee->value, 'web');

        $logger->log(event: 'role.updated', auditable: $role, oldValues: ['display_name' => 'A'], newValues: ['display_name' => 'B'], actor: $superAdmin);
        AuditLog::create([
            'actor_user_id' => null,
            'event' => 'user_access.super_admin_bootstrapped',
            'auditable_type' => $superAdmin->getMorphClass(),
            'auditable_id' => $superAdmin->id,
            'new_values' => ['actor_kind' => 'system_cli'],
            'created_at' => now('UTC'),
        ]);
        $logger->log(event: 'attendance.clock_in', auditable: $employee, actor: $employee);

        $this->actingAs($superAdmin)
            ->get('/access-control/history')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AccessControl/History/Index')
                ->where('logs.total', 2)
            );

        // Filter by System CLI actor.
        $this->actingAs($superAdmin)
            ->get('/access-control/history?actor_id=system')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.event', 'user_access.super_admin_bootstrapped')
            );

        // Filter by event and entity.
        $this->actingAs($superAdmin)
            ->get('/access-control/history?event=role.updated&entity=Role')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('logs.total', 1)
                ->where('logs.data.0.auditable_type', 'Role')
            );
    }

    public function test_role_and_permission_deactivation_take_effect_immediately_with_database_cache(): void
    {
        config()->set('cache.default', 'database');
        config()->set('permission.cache.store', 'database');
        app(PermissionRegistrar::class)->initializeCache();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $customPerm = Permission::query()->create([
            'name' => 'audit_logs.view_temp',
            'display_name' => 'Temp Audit View',
            'module' => 'audit_logs',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $customRole = Role::query()->create([
            'name' => 'temp_dept_mgr',
            'display_name' => 'Temp Dept Mgr',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $customRole->givePermissionTo([PermissionName::AuditLogsView->value, $customPerm->name]);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($customRole);
        $department = Department::factory()->create();

        $this->actingAs($user)->get('/audit-logs')->assertOk();

        // Deactivate role via HTTP endpoint -> access revoked immediately.
        $this->actingAs($superAdmin)
            ->post("/access-control/roles/{$customRole->id}/deactivate")
            ->assertSessionHas('success');

        $this->actingAs(User::query()->findOrFail($user->id))
            ->get('/audit-logs')
            ->assertForbidden();

        // Reactivate role -> access restored immediately.
        $this->actingAs($superAdmin)
            ->post("/access-control/roles/{$customRole->id}/activate")
            ->assertSessionHas('success');

        $this->actingAs(User::query()->findOrFail($user->id))
            ->get('/audit-logs')
            ->assertOk();

        // Custom permission deactivation takes effect immediately.
        $this->assertTrue(User::query()->findOrFail($user->id)->can($customPerm->name));
        $this->actingAs($superAdmin)
            ->post("/access-control/permissions/{$customPerm->id}/deactivate")
            ->assertSessionHas('success');
        $this->assertFalse(User::query()->findOrFail($user->id)->can($customPerm->name));

        $this->assertNotNull($department);
    }

    public function test_no_delete_routes_exist_for_rbac_resources_and_audit_logs_are_append_only(): void
    {
        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $role = Role::query()->create([
            'name' => 'immutable_test',
            'display_name' => 'Immutable Test',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $perm = Permission::query()->create([
            'name' => 'immutable.test',
            'display_name' => 'Immutable Test',
            'module' => 'immutable',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);

        $this->actingAs($superAdmin)->delete("/access-control/roles/{$role->id}")->assertStatus(405);
        $this->actingAs($superAdmin)->delete("/access-control/permissions/{$perm->id}")->assertStatus(405);

        $log = AuditLog::create(['event' => 'role.created', 'created_at' => now('UTC')]);

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_mysql_super_admin_guard_locks_and_prevents_removing_last_super_admin(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('MySQL-specific InnoDB row-locking test.');
        }

        $superAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $guard = app(SuperAdminGuard::class);

        try {
            DB::transaction(function () use ($guard, $superAdmin): void {
                $guard->assertNotLastActiveSuperAdmin($superAdmin);
            });
            $this->fail('Expected DomainException for last active Super Admin.');
        } catch (DomainException) {
            // Expected.
        }

        // Verify SyncUserRolesAction also leaves at least one active Super Admin.
        try {
            app(SyncUserRolesAction::class)->handle($superAdmin, [], $superAdmin);
            $this->fail('Expected DomainException for removing last active Super Admin.');
        } catch (DomainException) {
            // Expected.
        }

        $this->assertTrue($superAdmin->fresh()->isSuperAdmin());
    }

    private function makeUser(string $roleName): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($roleName);

        return $user;
    }
}
