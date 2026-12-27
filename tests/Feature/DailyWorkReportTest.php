<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\DailyReportStatus;
use App\Enums\RoleName;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyWorkReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_can_create_edit_submit_revise_resubmit_and_get_approved(): void
    {
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $employee = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $project = Project::factory()->create(['created_by' => $manager->id]);
        $task = Task::factory()->create(['project_id' => $project->id, 'created_by' => $manager->id]);

        // Create draft (non-task notes allowed alongside optional task link)
        $this->actingAs($employee)
            ->post('/daily-reports', [
                'work_date' => '2026-12-27',
                'completed_work' => 'Finished API validation.',
                'notes' => 'Attended sprint planning meeting.',
                'tasks' => [
                    ['task_id' => $task->id, 'summary' => 'Added FormRequest checks.'],
                ],
            ])
            ->assertSessionHas('success');

        $report = DailyWorkReport::firstOrFail();
        $this->assertSame(DailyReportStatus::Draft, $report->status);
        $this->assertDatabaseHas('daily_work_report_tasks', ['daily_work_report_id' => $report->id, 'task_id' => $task->id]);

        // Duplicate report for same date rejected via app check
        $this->actingAs($employee)
            ->post('/daily-reports', [
                'work_date' => '2026-12-27',
                'completed_work' => 'Duplicate attempt',
            ])
            ->assertSessionHas('error');

        // Edit draft succeeds
        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}", [
                'completed_work' => 'Finished API validation and tests.',
                'notes' => 'Sprint planning + code review.',
            ])
            ->assertSessionHas('success');

        // Submit report -> creates first Approval cycle row
        $this->actingAs($employee)
            ->post("/daily-reports/{$report->id}/submit")
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(DailyReportStatus::Submitted, $report->status);
        $this->assertNotNull($report->submitted_at);
        $this->assertSame(1, $report->approvals()->count());

        // Submitted report is read-only for owner
        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}", ['completed_work' => 'Tampered'])
            ->assertForbidden();

        // Request changes requires a comment
        $this->actingAs($manager)
            ->post("/daily-reports/{$report->id}/review", [
                'decision' => ApprovalStatus::ChangesRequested->value,
                'decision_note' => '',
            ])
            ->assertSessionHasErrors('decision_note');

        // Manager requests changes with note
        $this->actingAs($manager)
            ->post("/daily-reports/{$report->id}/review", [
                'decision' => ApprovalStatus::ChangesRequested->value,
                'decision_note' => 'Please add blocker status.',
            ])
            ->assertSessionHas('success');

        $this->assertSame(DailyReportStatus::ChangesRequested, $report->fresh()->status);

        // Employee edits & resubmits -> creates second Approval row preserving history
        $this->actingAs($employee)
            ->put("/daily-reports/{$report->id}", [
                'completed_work' => 'Finished API validation and tests.',
                'blockers' => 'None.',
            ])
            ->assertSessionHas('success');

        $this->actingAs($employee)
            ->post("/daily-reports/{$report->id}/submit")
            ->assertSessionHas('success');

        $this->assertSame(2, $report->approvals()->count());

        // Manager approves
        $this->actingAs($manager)
            ->post("/daily-reports/{$report->id}/review", [
                'decision' => ApprovalStatus::Approved->value,
                'decision_note' => 'Looks good.',
            ])
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(DailyReportStatus::Approved, $report->status);
        $this->assertSame($manager->id, $report->reviewed_by);
        $this->assertSame(1, $report->approvals()->where('status', ApprovalStatus::ChangesRequested->value)->count());
        $this->assertSame(1, $report->approvals()->where('status', ApprovalStatus::Approved->value)->count());
    }

    public function test_unique_constraint_prevents_duplicate_report_per_employee_date(): void
    {
        $employee = Employee::factory()->create();

        DailyWorkReport::factory()->create([
            'employee_id' => $employee->id,
            'work_date' => '2026-12-27',
        ]);

        $this->expectException(QueryException::class);

        DailyWorkReport::factory()->create([
            'employee_id' => $employee->id,
            'work_date' => '2026-12-27',
        ]);
    }

    public function test_authorization_blocks_unauthorized_access_and_self_approval(): void
    {
        $managerA = $this->makeUserWithEmployee(RoleName::Manager);
        $managerB = $this->makeUserWithEmployee(RoleName::Manager);
        $empA = $this->makeUserWithEmployee(RoleName::Employee, $managerA->employee);
        $admin = $this->makeUserWithEmployee(RoleName::Admin);

        $empReport = DailyWorkReport::factory()->create([
            'employee_id' => $empA->employee->id,
            'status' => DailyReportStatus::Submitted,
            'submitted_at' => now('UTC'),
        ]);
        $adminReport = DailyWorkReport::factory()->create([
            'employee_id' => $admin->employee->id,
            'status' => DailyReportStatus::Submitted,
            'submitted_at' => now('UTC'),
        ]);

        // Unrelated manager cannot view or review
        $this->actingAs($managerB)->get("/daily-reports/{$empReport->id}")->assertForbidden();
        $this->actingAs($managerB)->post("/daily-reports/{$empReport->id}/review", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();

        // Employee cannot open review queue
        $this->actingAs($empA)->get('/daily-reports/reviews')->assertForbidden();

        // Admin cannot approve own report
        $this->actingAs($admin)->post("/daily-reports/{$adminReport->id}/review", [
            'decision' => ApprovalStatus::Approved->value,
        ])->assertForbidden();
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
