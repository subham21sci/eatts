<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Attendance\ClockInAction;
use App\Enums\AttendanceEventType;
use App\Enums\AttendanceStatus;
use App\Enums\BreakType;
use App\Enums\RoleName;
use App\Enums\WorkMode;
use App\Models\AttendanceEvent;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_employee_can_clock_in_and_spoofed_client_timestamp_is_ignored(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-25 04:00:00', 'UTC'));
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employeeUser)
            ->post('/attendance/clock-in', [
                'work_mode' => WorkMode::Remote->value,
                'clocked_in_at' => '2020-01-01 00:00:00',
                'net_work_seconds' => 99999,
            ])
            ->assertRedirect(route('attendance.index'))
            ->assertSessionHas('success');

        $session = AttendanceSession::where('employee_id', $employeeUser->employee->id)->firstOrFail();
        $this->assertSame(WorkMode::Remote, $session->work_mode);
        $this->assertSame(AttendanceStatus::ClockedIn, $session->status);
        $this->assertSame(1, $session->active_flag);
        $this->assertSame('2026-12-25 04:00:00', $session->clocked_in_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25', $session->work_date->toDateString());
        $this->assertSame(0, $session->net_work_seconds);

        $this->assertDatabaseHas('attendance_events', [
            'attendance_session_id' => $session->id,
            'event_type' => AttendanceEventType::ClockIn->value,
            'actor_user_id' => $employeeUser->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'attendance.clock_in',
            'actor_user_id' => $employeeUser->id,
        ]);
    }

    public function test_duplicate_clock_in_is_prevented_by_action_and_http(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);
        $action = app(ClockInAction::class);

        $action->handle($employeeUser->employee, $employeeUser, WorkMode::Office);

        $this->actingAs($employeeUser)
            ->post('/attendance/clock-in', ['work_mode' => WorkMode::Remote->value])
            ->assertSessionHas('error');

        $this->assertSame(1, AttendanceSession::where('employee_id', $employeeUser->employee->id)->count());

        $this->expectException(DomainException::class);
        $action->handle($employeeUser->employee, $employeeUser, WorkMode::Office);
    }

    public function test_clock_out_without_active_session_is_rejected(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employeeUser)
            ->post('/attendance/clock-out')
            ->assertSessionHas('error');

        $this->assertSame(0, AttendanceEvent::count());
    }

    public function test_employee_can_start_and_end_breaks_and_durations_exclude_breaks(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        $this->travelTo(CarbonImmutable::parse('2026-12-25 04:00:00', 'UTC'));
        $this->actingAs($employeeUser)->post('/attendance/clock-in', ['work_mode' => WorkMode::Office->value]);

        // Start lunch break after 2 hours
        $this->travelTo(CarbonImmutable::parse('2026-12-25 06:00:00', 'UTC'));
        $this->actingAs($employeeUser)
            ->post('/attendance/breaks/start', ['break_type' => BreakType::Lunch->value])
            ->assertRedirect(route('attendance.index'));

        $session = AttendanceSession::where('employee_id', $employeeUser->employee->id)->firstOrFail();
        $this->assertSame(AttendanceStatus::OnBreak, $session->status);

        // Duplicate active break must be prevented
        $this->actingAs($employeeUser)
            ->post('/attendance/breaks/start', ['break_type' => BreakType::Short->value])
            ->assertSessionHas('error');
        $this->assertSame(1, BreakSession::where('attendance_session_id', $session->id)->count());

        // End break after 30 minutes (1800s)
        $this->travelTo(CarbonImmutable::parse('2026-12-25 06:30:00', 'UTC'));
        $this->actingAs($employeeUser)
            ->post('/attendance/breaks/end')
            ->assertRedirect(route('attendance.index'));

        $break = BreakSession::where('attendance_session_id', $session->id)->firstOrFail();
        $this->assertSame(1800, $break->duration_seconds);
        $this->assertNull($break->active_flag);

        // Clock out at 12:00 UTC (total 8h = 28800s, break 30m = 1800s, net = 27000s)
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
        $this->actingAs($employeeUser)
            ->post('/attendance/clock-out')
            ->assertRedirect(route('attendance.index'));

        $session->refresh();
        $this->assertSame(AttendanceStatus::ClockedOut, $session->status);
        $this->assertNull($session->active_flag);
        $this->assertSame(1800, $session->total_break_seconds);
        $this->assertSame(27000, $session->net_work_seconds);
        $this->assertSame(4, AttendanceEvent::where('attendance_session_id', $session->id)->count());
    }

    public function test_clock_out_while_break_is_active_is_strictly_rejected(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employeeUser)->post('/attendance/clock-in', ['work_mode' => WorkMode::Office->value]);
        $this->actingAs($employeeUser)->post('/attendance/breaks/start', ['break_type' => BreakType::General->value]);

        $this->actingAs($employeeUser)
            ->post('/attendance/clock-out')
            ->assertSessionHas('error', 'You must end your active break before clocking out.');

        $session = AttendanceSession::where('employee_id', $employeeUser->employee->id)->firstOrFail();
        $this->assertSame(AttendanceStatus::OnBreak, $session->status);
        $this->assertSame(1, $session->active_flag);
        $this->assertNull($session->clocked_out_at);
    }

    public function test_cannot_start_break_without_active_attendance_session(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        $this->actingAs($employeeUser)
            ->post('/attendance/breaks/start', ['break_type' => BreakType::Short->value])
            ->assertSessionHas('error');

        $this->assertSame(0, BreakSession::count());
    }

    public function test_cross_midnight_shift_preserves_utc_and_uses_ist_work_date(): void
    {
        $employeeUser = $this->makeUserWithEmployee(RoleName::Employee);

        // 2026-12-25 18:45 UTC === 2026-12-26 00:15 IST
        $this->travelTo(CarbonImmutable::parse('2026-12-25 18:45:00', 'UTC'));
        $this->actingAs($employeeUser)->post('/attendance/clock-in', ['work_mode' => WorkMode::Remote->value]);

        $session = AttendanceSession::where('employee_id', $employeeUser->employee->id)->firstOrFail();
        $this->assertSame('2026-12-26', $session->work_date->toDateString());
        $this->assertSame('2026-12-25 18:45:00', $session->clocked_in_at->format('Y-m-d H:i:s'));
    }

    public function test_attendance_authorization_and_team_scoping(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $manager = $this->makeUserWithEmployee(RoleName::Manager);
        $directReport = $this->makeUserWithEmployee(RoleName::Employee, $manager->employee);
        $otherEmployee = $this->makeUserWithEmployee(RoleName::Employee);

        $reportSession = AttendanceSession::factory()->clockedOut()->create([
            'employee_id' => $directReport->employee->id,
        ]);
        $otherSession = AttendanceSession::factory()->clockedOut()->create([
            'employee_id' => $otherEmployee->employee->id,
        ]);

        // Employee cannot view another employee's session or team view
        $this->actingAs($directReport)->get("/attendance/{$otherSession->id}")->assertForbidden();
        $this->actingAs($directReport)->get('/attendance/team')->assertForbidden();
        $this->actingAs($directReport)->get("/attendance/{$reportSession->id}")->assertOk();

        // Manager sees direct report, forbidden on other employee
        $this->actingAs($manager)->get("/attendance/{$reportSession->id}")->assertOk();
        $this->actingAs($manager)->get("/attendance/{$otherSession->id}")->assertForbidden();
        $this->actingAs($manager)
            ->get('/attendance/team')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Team')
                ->where('sessions.total', 1),
            );

        // Admin sees all sessions
        $this->actingAs($admin)
            ->get('/attendance/team')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Attendance/Team')
                ->where('sessions.total', 2),
            );

        // No delete endpoint exists
        $this->actingAs($admin)->delete("/attendance/{$reportSession->id}")->assertStatus(405);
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
