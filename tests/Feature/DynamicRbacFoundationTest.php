<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\BootstrapSuperAdminCommand;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DynamicRbacFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_schema_has_extended_role_and_permission_columns_and_custom_models_configured(): void
    {
        $this->assertTrue(Schema::hasColumns('roles', [
            'id', 'name', 'display_name', 'description', 'guard_name', 'is_active', 'is_system',
        ]));
        $this->assertTrue(Schema::hasColumns('permissions', [
            'id', 'name', 'display_name', 'description', 'module', 'guard_name', 'is_active', 'is_system',
        ]));

        $this->assertSame(Role::class, config('permission.models.role'));
        $this->assertSame(Permission::class, config('permission.models.permission'));
        $this->assertInstanceOf(Role::class, Role::findByName(Role::SUPER_ADMIN, 'web'));
        $this->assertInstanceOf(Permission::class, Permission::findByName(PermissionName::RolesView->value, 'web'));
    }

    public function test_backfill_and_seeder_preserve_existing_roles_permissions_and_unique_constraints(): void
    {
        $this->assertSame(42, count(PermissionName::applicationValues()));
        $this->assertSame(11, count(PermissionName::rbacManagementValues()));
        $this->assertSame(53, Permission::query()->where('guard_name', 'web')->count());

        foreach (PermissionName::rbacManagementValues() as $rbacPermissionName) {
            $permission = Permission::query()->where('name', $rbacPermissionName)->firstOrFail();
            $this->assertSame('web', $permission->guard_name);
            $this->assertTrue($permission->is_active);
            $this->assertTrue($permission->is_system);
            $this->assertNotEmpty($permission->module);
            $this->assertNotEmpty($permission->display_name);
        }

        $superAdmin = Role::query()->where('name', Role::SUPER_ADMIN)->firstOrFail();
        $admin = Role::query()->where('name', RoleName::Admin->value)->firstOrFail();
        $manager = Role::query()->where('name', RoleName::Manager->value)->firstOrFail();
        $employee = Role::query()->where('name', RoleName::Employee->value)->firstOrFail();

        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertTrue($superAdmin->isProtectedSystemRole());
        $this->assertTrue($superAdmin->is_active);
        $this->assertTrue($superAdmin->is_system);
        $this->assertSame(53, $superAdmin->permissions()->count());

        $this->assertTrue($admin->is_system);
        $this->assertTrue($manager->is_system);
        $this->assertTrue($employee->is_system);
        $this->assertSame(42, $admin->permissions()->count());
        $this->assertSame(29, $manager->permissions()->count());
        $this->assertSame(13, $employee->permissions()->count());

        foreach (PermissionName::rbacManagementValues() as $rbacPerm) {
            $this->assertFalse($admin->hasPermissionTo($rbacPerm));
            $this->assertFalse($manager->hasPermissionTo($rbacPerm));
            $this->assertFalse($employee->hasPermissionTo($rbacPerm));
        }

        // Unique constraints remain enforced.
        $this->expectException(QueryException::class);
        DB::table('roles')->insert([
            'name' => RoleName::Admin->value,
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);
    }

    public function test_custom_models_have_boolean_casts_and_no_global_active_scope(): void
    {
        $inactiveRole = Role::query()->create([
            'name' => 'legacy_reviewer',
            'display_name' => 'Legacy Reviewer',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $inactivePermission = Permission::query()->create([
            'name' => 'legacy.export',
            'display_name' => 'Legacy Export',
            'module' => 'legacy',
            'guard_name' => 'web',
            'is_active' => false,
            'is_system' => false,
        ]);

        $this->assertSame(false, $inactiveRole->fresh()->is_active);
        $this->assertSame(false, $inactiveRole->fresh()->is_system);
        $this->assertSame(false, $inactivePermission->fresh()->is_active);
        $this->assertSame(false, $inactivePermission->fresh()->is_system);

        // No global scope hides inactive records from normal queries.
        $this->assertNotNull(Role::query()->where('name', 'legacy_reviewer')->first());
        $this->assertNotNull(Permission::query()->where('name', 'legacy.export')->first());
        $this->assertNull(Role::active()->where('name', 'legacy_reviewer')->first());
        $this->assertNull(Permission::active()->where('name', 'legacy.export')->first());
    }

    public function test_multiple_active_roles_and_direct_permissions_combine_properly(): void
    {
        $roleA = Role::query()->create([
            'name' => 'department_viewer',
            'display_name' => 'Department Viewer',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $roleA->givePermissionTo(PermissionName::DepartmentsView->value);

        $roleB = Role::query()->create([
            'name' => 'audit_reader',
            'display_name' => 'Audit Reader',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $roleB->givePermissionTo(PermissionName::AuditLogsView->value);

        $user = User::factory()->create();
        $user->assignRole([$roleA, $roleB]);
        $user->givePermissionTo(PermissionName::ReportsExport->value);

        $this->assertTrue($user->hasRole('department_viewer'));
        $this->assertTrue($user->hasRole('audit_reader'));
        $this->assertTrue($user->hasAnyRole(['department_viewer', 'non_existent']));
        $this->assertTrue($user->hasPermissionTo(PermissionName::DepartmentsView->value));
        $this->assertTrue($user->hasPermissionTo(PermissionName::AuditLogsView->value));
        $this->assertTrue($user->hasDirectPermission(PermissionName::ReportsExport->value));
        $this->assertTrue($user->can(PermissionName::DepartmentsView->value));
        $this->assertTrue($user->can(PermissionName::AuditLogsView->value));
        $this->assertTrue($user->can(PermissionName::ReportsExport->value));

        $effectiveNames = $user->getAllPermissions()->pluck('name')->all();
        $this->assertEqualsCanonicalizing([
            PermissionName::DepartmentsView->value,
            PermissionName::AuditLogsView->value,
            PermissionName::ReportsExport->value,
        ], $effectiveNames);

        // Existing policy still works through Gate/can.
        $department = Department::factory()->create();
        $this->assertTrue($user->can('view', $department));
        $this->assertFalse($user->can('create', Department::class));
    }

    public function test_inactive_role_contributes_no_access_and_reactivation_restores_it(): void
    {
        $role = Role::query()->create([
            'name' => 'dept_manager_custom',
            'display_name' => 'Custom Dept Manager',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->givePermissionTo(PermissionName::DepartmentsManage->value);

        $user = User::factory()->create();
        $user->assignRole($role);

        $this->assertTrue($user->hasRole('dept_manager_custom'));
        $this->assertTrue($user->can(PermissionName::DepartmentsManage->value));
        $this->assertTrue($user->can('create', Department::class));

        // Deactivate the role.
        $role->update(['is_active' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $freshUser = User::query()->findOrFail($user->id);

        // Historical relationship remains stored.
        $this->assertTrue($freshUser->roles->contains('id', $role->id));

        // Effective access is completely revoked.
        $this->assertFalse($freshUser->hasRole('dept_manager_custom'));
        $this->assertFalse($freshUser->hasAnyRole(['dept_manager_custom']));
        $this->assertFalse($freshUser->hasPermissionTo(PermissionName::DepartmentsManage->value));
        $this->assertFalse($freshUser->hasPermissionViaRole(Permission::findByName(PermissionName::DepartmentsManage->value, 'web')));
        $this->assertFalse($freshUser->can(PermissionName::DepartmentsManage->value));
        $this->assertFalse($freshUser->can('create', Department::class));
        $this->assertCount(0, $freshUser->getPermissionsViaRoles());
        $this->assertCount(0, $freshUser->getAllPermissions());
        $this->assertCount(0, $freshUser->getRoleNames());

        // Reactivate the role.
        $role->update(['is_active' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $reactivatedUser = User::query()->findOrFail($user->id);
        $this->assertTrue($reactivatedUser->hasRole('dept_manager_custom'));
        $this->assertTrue($reactivatedUser->can(PermissionName::DepartmentsManage->value));
        $this->assertTrue($reactivatedUser->can('create', Department::class));
    }

    public function test_inactive_permission_denies_both_role_and_direct_access_and_reactivation_restores_it(): void
    {
        $permission = Permission::query()->create([
            'name' => 'custom.feature_access',
            'display_name' => 'Custom Feature Access',
            'module' => 'custom',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);

        $role = Role::query()->create([
            'name' => 'custom_feature_role',
            'display_name' => 'Custom Feature Role',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->givePermissionTo($permission);

        $user = User::factory()->create();
        $user->assignRole($role);
        $user->givePermissionTo($permission);

        $this->assertTrue($user->hasPermissionTo($permission->name));
        $this->assertTrue($user->hasDirectPermission($permission->name));
        $this->assertTrue($user->can($permission->name));

        // Deactivate permission: even direct grant must NOT override inactive status.
        $permission->update(['is_active' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $freshUser = User::query()->findOrFail($user->id);

        // Historical direct pivot remains stored.
        $this->assertTrue($freshUser->permissions->contains('id', $permission->id));

        $this->assertFalse($freshUser->hasPermissionTo($permission->name));
        $this->assertFalse($freshUser->hasDirectPermission($permission->name));
        $this->assertFalse($freshUser->hasPermissionViaRole(Permission::findByName($permission->name, 'web')));
        $this->assertFalse($freshUser->can($permission->name));
        $this->assertCount(0, $freshUser->getPermissionsViaRoles());
        $this->assertCount(0, $freshUser->getAllPermissions());

        // Reactivate permission.
        $permission->update(['is_active' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $reactivatedUser = User::query()->findOrFail($user->id);
        $this->assertTrue($reactivatedUser->hasPermissionTo($permission->name));
        $this->assertTrue($reactivatedUser->hasDirectPermission($permission->name));
        $this->assertTrue($reactivatedUser->can($permission->name));
    }

    public function test_permission_cache_works_with_database_store_and_custom_models(): void
    {
        config()->set('cache.default', 'database');
        config()->set('permission.cache.store', 'database');
        app(PermissionRegistrar::class)->initializeCache();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::query()->create([
            'name' => 'cache_check.view',
            'display_name' => 'Cache Check View',
            'module' => 'cache_check',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);

        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        $this->assertTrue($user->can('cache_check.view'));
        $this->assertTrue(Cache::store('database')->has((string) config('permission.cache.key')));

        $permission->update(['is_active' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $freshUser = User::query()->findOrFail($user->id);
        $this->assertFalse($freshUser->can('cache_check.view'));
    }

    public function test_bootstrap_super_admin_fails_safely_when_designated_account_does_not_exist(): void
    {
        $admin = User::factory()->create(['email' => 'admin@eatts.local', 'is_active' => true]);
        $admin->assignRole(RoleName::Admin->value);

        $exitCode = Artisan::call('app:bootstrap-super-admin');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString(BootstrapSuperAdminCommand::DESIGNATED_EMAIL, Artisan::output());
        $this->assertFalse($admin->fresh()->hasRole(Role::SUPER_ADMIN));
        $this->assertSame(0, DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', Role::SUPER_ADMIN)
            ->count());
    }

    public function test_bootstrap_super_admin_fails_safely_when_designated_account_is_inactive(): void
    {
        $target = User::factory()->create([
            'email' => BootstrapSuperAdminCommand::DESIGNATED_EMAIL,
            'is_active' => false,
        ]);

        $exitCode = Artisan::call('app:bootstrap-super-admin');

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('inactive', strtolower(Artisan::output()));
        $this->assertFalse($target->fresh()->roles()->where('name', Role::SUPER_ADMIN)->exists());
    }

    public function test_bootstrap_super_admin_assigns_role_preserves_existing_roles_logs_audit_and_is_idempotent(): void
    {
        $admin = User::factory()->create(['email' => 'admin@eatts.local', 'is_active' => true]);
        $admin->assignRole(RoleName::Admin->value);

        $target = User::factory()->create([
            'email' => BootstrapSuperAdminCommand::DESIGNATED_EMAIL,
            'is_active' => true,
        ]);
        $target->assignRole(RoleName::Employee->value);

        $this->artisan('app:bootstrap-super-admin')
            ->expectsConfirmation('Assign the protected "super_admin" role to this account while preserving existing roles?', 'yes')
            ->assertExitCode(0);

        $freshTarget = User::query()->findOrFail($target->id);
        $this->assertTrue($freshTarget->isSuperAdmin());
        $this->assertTrue($freshTarget->hasRole(RoleName::Employee->value));
        $this->assertTrue($freshTarget->hasRole(Role::SUPER_ADMIN));
        $this->assertFalse($admin->fresh()->isSuperAdmin());

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'user_access.super_admin_bootstrapped',
            'actor_user_id' => null,
            'auditable_id' => $target->id,
        ]);

        $bootstrapLog = AuditLog::query()
            ->where('event', 'user_access.super_admin_bootstrapped')
            ->where('auditable_id', $target->id)
            ->firstOrFail();
        $this->assertNull($bootstrapLog->actor_user_id);
        $this->assertSame('system_cli', $bootstrapLog->new_values['actor_kind']);
        $this->assertSame('artisan:app:bootstrap-super-admin', $bootstrapLog->new_values['source']);
        $this->assertSame([RoleName::Employee->value], $bootstrapLog->old_values['roles']);
        $this->assertEqualsCanonicalizing([RoleName::Employee->value, Role::SUPER_ADMIN], $bootstrapLog->new_values['roles']);

        // Repeated run is idempotent and does not duplicate assignments or audit records.
        $this->artisan('app:bootstrap-super-admin')->assertExitCode(0);

        $this->assertSame(1, DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', Role::SUPER_ADMIN)
            ->where('model_has_roles.model_id', $target->id)
            ->count());
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'user_access.super_admin_bootstrapped')
            ->count());
    }

    public function test_bootstrap_super_admin_requires_force_in_non_interactive_mode(): void
    {
        $target = User::factory()->create([
            'email' => BootstrapSuperAdminCommand::DESIGNATED_EMAIL,
            'is_active' => true,
        ]);

        $exitWithoutForce = Artisan::call('app:bootstrap-super-admin', ['--no-interaction' => true]);

        $this->assertSame(1, $exitWithoutForce);
        $this->assertStringContainsString('--force', Artisan::output());
        $this->assertFalse($target->fresh()->isSuperAdmin());
        $this->assertSame(0, AuditLog::query()
            ->where('event', 'user_access.super_admin_bootstrapped')
            ->count());

        $exitWithForce = Artisan::call('app:bootstrap-super-admin', [
            '--no-interaction' => true,
            '--force' => true,
        ]);

        $this->assertSame(0, $exitWithForce);
        $this->assertTrue($target->fresh()->isSuperAdmin());
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'user_access.super_admin_bootstrapped')
            ->where('auditable_id', $target->id)
            ->whereNull('actor_user_id')
            ->count());
    }

    public function test_bootstrap_super_admin_aborts_when_interactive_confirmation_declined(): void
    {
        $target = User::factory()->create([
            'email' => BootstrapSuperAdminCommand::DESIGNATED_EMAIL,
            'is_active' => true,
        ]);

        $this->artisan('app:bootstrap-super-admin')
            ->expectsConfirmation('Assign the protected "super_admin" role to this account while preserving existing roles?', 'no')
            ->assertExitCode(1);

        $this->assertFalse($target->fresh()->isSuperAdmin());
        $this->assertSame(0, AuditLog::query()
            ->where('event', 'user_access.super_admin_bootstrapped')
            ->count());
    }

    public function test_seeders_are_idempotent_and_never_overwrite_custom_role_permissions_or_grant_super_admin(): void
    {
        $manager = Role::query()->where('name', RoleName::Manager->value)->firstOrFail();
        $manager->update([
            'display_name' => 'Custom Team Lead',
            'description' => 'Customized description',
        ]);
        $customPermission = Permission::query()->create([
            'name' => 'custom.manager_perk',
            'display_name' => 'Custom Manager Perk',
            'module' => 'custom',
            'guard_name' => 'web',
            'is_active' => true,
            'is_system' => false,
        ]);
        $manager->givePermissionTo($customPermission);
        $manager->revokePermissionTo(PermissionName::ReportsExport->value);

        $roleCountBefore = Role::query()->count();
        $permissionCountBefore = Permission::query()->count();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $manager->refresh();
        $this->assertSame($roleCountBefore, Role::query()->count());
        $this->assertSame($permissionCountBefore, Permission::query()->count());
        $this->assertSame('Custom Team Lead', $manager->display_name);
        $this->assertSame('Customized description', $manager->description);
        $this->assertTrue($manager->hasPermissionTo('custom.manager_perk'));
        $this->assertFalse($manager->hasPermissionTo(PermissionName::ReportsExport->value));

        // DatabaseSeeder preserves multi-role assignments and never assigns super_admin.
        app()->detectEnvironment(static fn (): string => 'local');
        try {
            $devAdmin = User::factory()->create([
                'email' => 'admin@eatts.local',
                'is_active' => true,
            ]);
            $devAdmin->assignRole([RoleName::Admin->value, RoleName::Manager->value]);
            $devAdmin->givePermissionTo($customPermission);

            $this->seed(DatabaseSeeder::class);

            $freshDevAdmin = User::query()->findOrFail($devAdmin->id);
            $this->assertTrue($freshDevAdmin->hasRole(RoleName::Admin->value));
            $this->assertTrue($freshDevAdmin->hasRole(RoleName::Manager->value));
            $this->assertTrue($freshDevAdmin->hasDirectPermission($customPermission->name));
            $this->assertFalse($freshDevAdmin->hasRole(Role::SUPER_ADMIN));
        } finally {
            app()->detectEnvironment(static fn (): string => 'testing');
        }
    }

    public function test_backfill_migration_down_does_not_remove_super_admin_role_or_assignments(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::SUPER_ADMIN);

        $migration = require database_path('migrations/2026_12_27_065437_backfill_dynamic_rbac_metadata_and_super_admin_role.php');
        $migration->down();

        $this->assertNotNull(Role::query()->where('name', Role::SUPER_ADMIN)->first());
        $this->assertTrue($user->fresh()->hasRole(Role::SUPER_ADMIN));
    }
}
