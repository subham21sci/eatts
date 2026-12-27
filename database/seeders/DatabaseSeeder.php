<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Enums\WorkMode;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (! app()->isLocal()) {
            return;
        }

        $engineering = Department::firstOrCreate(
            ['code' => 'ENG'],
            ['name' => 'Engineering', 'is_active' => true],
        );

        $devPassword = Hash::make('ChangeMe123!');

        $adminUser = User::firstOrCreate(
            ['email' => 'admin@eatts.local'],
            [
                'name' => 'System Admin',
                'password' => $devPassword,
                'email_verified_at' => now('UTC'),
                'is_active' => true,
            ],
        );
        $this->assignInitialRoleIfEmpty($adminUser, RoleName::Admin->value);
        Employee::firstOrCreate(
            ['user_id' => $adminUser->id],
            [
                'department_id' => $engineering->id,
                'employee_code' => 'EMP-0001',
                'job_title' => 'System Administrator',
                'default_work_mode' => WorkMode::Office,
                'joined_on' => '2026-01-01',
                'is_active' => true,
            ],
        );

        $managerUser = User::firstOrCreate(
            ['email' => 'manager@eatts.local'],
            [
                'name' => 'Priya Manager',
                'password' => $devPassword,
                'email_verified_at' => now('UTC'),
                'is_active' => true,
            ],
        );
        $this->assignInitialRoleIfEmpty($managerUser, RoleName::Manager->value);
        $managerEmployee = Employee::firstOrCreate(
            ['user_id' => $managerUser->id],
            [
                'department_id' => $engineering->id,
                'employee_code' => 'EMP-0002',
                'job_title' => 'Engineering Manager',
                'default_work_mode' => WorkMode::Office,
                'joined_on' => '2026-01-15',
                'is_active' => true,
            ],
        );

        $employeeUser = User::firstOrCreate(
            ['email' => 'employee@eatts.local'],
            [
                'name' => 'Rahul Employee',
                'password' => $devPassword,
                'email_verified_at' => now('UTC'),
                'is_active' => true,
            ],
        );
        $this->assignInitialRoleIfEmpty($employeeUser, RoleName::Employee->value);
        Employee::firstOrCreate(
            ['user_id' => $employeeUser->id],
            [
                'department_id' => $engineering->id,
                'manager_id' => $managerEmployee->id,
                'employee_code' => 'EMP-0003',
                'job_title' => 'Software Engineer',
                'default_work_mode' => WorkMode::Remote,
                'joined_on' => '2026-02-01',
                'is_active' => true,
            ],
        );
    }

    /**
     * Never overwrite existing multi-role or direct-permission assignments,
     * and never assign super_admin via DatabaseSeeder.
     */
    private function assignInitialRoleIfEmpty(User $user, string $roleName): void
    {
        if ($user->roles()->exists()) {
            return;
        }

        $user->assignRole($roleName);
    }
}
