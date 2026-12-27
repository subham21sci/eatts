<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\Reports\CsvExporter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuditAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_csv_exporter_neutralizes_formula_injection_prefixes(): void
    {
        $exporter = app(CsvExporter::class);

        $this->assertSame("'=SUM(A1:A2)", $exporter->sanitizeCell('=SUM(A1:A2)'));
        $this->assertSame("'+cmd|' /C calc'!A0", $exporter->sanitizeCell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-10+20", $exporter->sanitizeCell('-10+20'));
        $this->assertSame("'@HYPERLINK(\"evil\")", $exporter->sanitizeCell('@HYPERLINK("evil")'));
        $this->assertSame("'\ttab", $exporter->sanitizeCell("\ttab"));
        $this->assertSame("'\rcr", $exporter->sanitizeCell("\rcr"));
        $this->assertSame('Safe Text', $exporter->sanitizeCell('Safe Text'));
        $this->assertSame('42', $exporter->sanitizeCell(42));
    }

    public function test_project_csv_export_enforces_authorization_and_sanitizes_output(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $employee = $this->makeUserWithEmployee(RoleName::Employee);

        Project::factory()->create([
            'code' => 'SAFE-1',
            'name' => '=HYPERLINK("http://evil")',
            'created_by' => $admin->id,
        ]);

        // Employee forbidden
        $this->actingAs($employee)->get('/reports/projects/export')->assertForbidden();

        // Admin receives streamed CSV with sanitized cell
        $response = $this->actingAs($admin)->get('/reports/projects/export');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(", $csv);
    }

    public function test_enhanced_audit_viewer_filters_by_actor_module_and_date(): void
    {
        $admin = $this->makeUserWithEmployee(RoleName::Admin);
        $otherUser = $this->makeUserWithEmployee(RoleName::Manager);

        AuditLog::create([
            'actor_user_id' => $otherUser->id,
            'event' => 'daily_report.approved',
            'auditable_type' => DailyWorkReport::class,
            'auditable_id' => 10,
            'old_values' => ['status' => 'submitted'],
            'new_values' => ['status' => 'approved'],
            'created_at' => '2026-12-27 06:00:00',
        ]);

        AuditLog::create([
            'actor_user_id' => $admin->id,
            'event' => 'project.created',
            'auditable_type' => Project::class,
            'auditable_id' => 5,
            'new_values' => ['name' => 'Other'],
            'created_at' => '2026-12-20 06:00:00',
        ]);

        $this->actingAs($admin)
            ->get("/audit-logs?actor_id={$otherUser->id}&module=DailyWorkReport&from=2026-12-27&to=2026-12-27")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AuditLogs/Index')
                ->where('logs.total', 1)
                ->where('logs.data.0.event', 'daily_report.approved'),
            );

        $this->actingAs($otherUser)->get('/audit-logs')->assertForbidden();
    }

    private function makeUserWithEmployee(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $user->setRelation('employee', $employee);

        return $user;
    }
}
