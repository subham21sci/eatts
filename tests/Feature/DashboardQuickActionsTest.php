<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DailyReportStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\RoleName;
use App\Models\AttendanceSession;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardQuickActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_dashboard_shows_my_day_attendance_tasks_and_report_status(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);

        $project = Project::factory()->create(['created_by' => $manager->id, 'code' => 'DSH-1']);
        ProjectMember::create([
            'project_id' => $project->id,
            'employee_id' => $employee->employee->id,
            'project_role' => ProjectMemberRole::Member,
            'added_by' => $manager->id,
            'joined_at' => now('UTC'),
            'active_flag' => 1,
        ]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id, 'title' => 'Dashboard Task']);
        TaskAssignment::create([
            'task_id' => $task->id,
            'employee_id' => $employee->employee->id,
            'assigned_by' => $manager->id,
            'assigned_at' => now('UTC'),
            'active_flag' => 1,
        ]);

        $this->actingAs($employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('myDay.canTrackAttendance', true)
                ->where('myDay.canTrackTime', true)
                ->where('myDay.canManageDailyReport', true)
                ->where('myDay.attendance', null)
                ->where('myDay.activeTimer', null)
                ->has('myDay.trackableTasks', 1)
                ->where('myDay.todayReport', null)
                ->has('teamActions', 0)
            );
    }

    public function test_manager_dashboard_shows_scoped_team_pending_actions_and_own_my_day(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $directReport = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $unrelated = $this->makeUserWithEmployee(RoleName::Employee);

        DailyWorkReport::factory()->create([
            'employee_id' => $directReport->employee->id,
            'status' => DailyReportStatus::Submitted,
            'submitted_at' => now('UTC'),
        ]);
        DailyWorkReport::factory()->create([
            'employee_id' => $unrelated->employee->id,
            'status' => DailyReportStatus::Submitted,
            'submitted_at' => now('UTC'),
        ]);

        AttendanceSession::create([
            'employee_id' => $directReport->employee->id,
            'work_date' => now('Asia/Kolkata')->toDateString(),
            'work_mode' => 'office',
            'status' => 'clocked_in',
            'clocked_in_at' => now('UTC')->subHour(),
            'active_flag' => 1,
        ]);

        $this->actingAs($manager)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('myDay.canTrackAttendance', true)
                ->has('teamActions', 3)
                ->where('teamActions.0.value', 1)
                ->where('teamActions.2.value', 1)
            );
    }

    public function test_user_without_employee_profile_hides_my_day_cleanly(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleName::Admin->value);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('myDay', null)
                ->where('profile', null)
                ->has('teamActions', 3)
            );
    }

    private function makeUserWithEmployee(RoleName $role, ?Employee $manager = null): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role->value);
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
            'manager_id' => $manager?->id,
        ]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
