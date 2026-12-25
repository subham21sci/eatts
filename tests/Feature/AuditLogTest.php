<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_audit_logger_redacts_sensitive_keys_recursively(): void
    {
        $log = app(AuditLogger::class)->log(
            event: 'security.test',
            newValues: [
                'email' => 'safe@example.com',
                'password' => 'super-secret',
                'nested' => [
                    'api_key' => 'key-123',
                    'token' => 'tok-456',
                    'label' => 'keep-me',
                ],
            ],
        );

        $this->assertSame('safe@example.com', $log->new_values['email']);
        $this->assertSame('[REDACTED]', $log->new_values['password']);
        $this->assertSame('[REDACTED]', $log->new_values['nested']['api_key']);
        $this->assertSame('[REDACTED]', $log->new_values['nested']['token']);
        $this->assertSame('keep-me', $log->new_values['nested']['label']);
    }

    public function test_audit_logs_cannot_be_updated_or_deleted_via_model(): void
    {
        $log = AuditLog::create([
            'event' => 'immutable.event',
            'created_at' => now('UTC'),
        ]);

        try {
            $log->update(['event' => 'tampered']);
            $this->fail('Expected LogicException when updating an audit log.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        try {
            $log->delete();
            $this->fail('Expected LogicException when deleting an audit log.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'event' => 'immutable.event']);
    }

    public function test_admin_can_view_and_filter_audit_logs(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleName::Admin->value);

        AuditLog::create(['event' => 'employee.created', 'created_at' => now('UTC')]);
        AuditLog::create(['event' => 'auth.login', 'created_at' => now('UTC')]);

        $this->actingAs($admin)
            ->get('/audit-logs?event=employee.')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AuditLogs/Index')
                ->where('logs.total', 1)
                ->where('logs.data.0.event', 'employee.created'),
            );
    }

    public function test_non_admin_cannot_view_audit_logs(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(RoleName::Manager->value);

        $this->actingAs($manager)
            ->get('/audit-logs')
            ->assertForbidden();
    }
}
