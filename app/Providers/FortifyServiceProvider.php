<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);

        Fortify::loginView(fn (Request $request) => Inertia::render('Auth/Login', [
            'status' => $request->session()->get('status'),
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('Auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Auth/ResetPassword', [
            'email' => $request->query('email', ''),
            'token' => (string) $request->route('token'),
        ]));

        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower((string) $request->input(Fortify::username()));
            $user = User::where('email', $email)->first();

            if (! $user instanceof User || ! Hash::check((string) $request->input('password'), $user->password)) {
                app(AuditLogger::class)->log(
                    event: 'auth.login_failed',
                    auditable: $user,
                    newValues: ['email' => $email],
                    request: $request,
                );

                return null;
            }

            if (! $user->isAccountActive()) {
                app(AuditLogger::class)->log(
                    event: 'auth.login_blocked_inactive',
                    auditable: $user,
                    actor: $user,
                    request: $request,
                );

                throw ValidationException::withMessages([
                    Fortify::username() => ['Your account has been deactivated. Please contact an administrator.'],
                ]);
            }

            return $user;
        });

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request));
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log(
                    event: 'auth.login',
                    auditable: $event->user,
                    actor: $event->user,
                );
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log(
                    event: 'auth.logout',
                    auditable: $event->user,
                    actor: $event->user,
                );
            }
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            if ($event->user instanceof User) {
                app(AuditLogger::class)->log(
                    event: 'auth.password_reset',
                    auditable: $event->user,
                    actor: $event->user,
                );
            }
        });
    }
}
