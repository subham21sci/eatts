<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_login_page_renders_with_inertia(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('canResetPassword', true),
            );
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Self Register',
            'email' => 'self@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertNotFound();
    }

    public function test_active_user_can_login_and_logout_with_audit_events(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $user->assignRole(RoleName::Employee->value);
        Employee::factory()->create(['user_id' => $user->id]);

        $this->post('/login', [
            'email' => 'alice@example.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login',
            'actor_user_id' => $user->id,
        ]);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.logout',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_invalid_credentials_are_rejected_and_password_is_not_audited(): void
    {
        $user = User::factory()->create(['email' => 'bob@example.com']);

        $this->post('/login', [
            'email' => 'bob@example.com',
            'password' => 'wrong-secret-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $log = AuditLog::where('event', 'auth.login_failed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->auditable_id);
        $this->assertStringNotContainsString('wrong-secret-password', json_encode($log->new_values));
    }

    public function test_deactivated_user_cannot_login(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'inactive@example.com']);
        $user->assignRole(RoleName::Employee->value);

        $this->post('/login', [
            'email' => 'inactive@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.login_blocked_inactive',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_deactivated_employee_session_is_terminated_by_middleware(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleName::Employee->value);
        Employee::factory()->inactive()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.session_terminated_inactive',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_guest_cannot_access_protected_routes(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/employees')->assertRedirect(route('login'));
        $this->get('/audit-logs')->assertRedirect(route('login'));
    }

    public function test_forgot_password_page_and_reset_request_work(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        User::factory()->create(['email' => 'limit@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'limit@example.com',
                'password' => 'wrong',
            ]);
        }

        $this->post('/login', [
            'email' => 'limit@example.com',
            'password' => 'wrong',
        ])->assertStatus(429);
    }
}
