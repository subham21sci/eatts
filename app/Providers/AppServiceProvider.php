<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserAccessPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserAccessPolicy::class);

        /*
         * Invariant-safe Super Admin authorization:
         * Active Super Admins bypass dot-notation permission checks (e.g. "roles.view",
         * "employees.update") independently of editable role_has_permissions rows.
         * Policy methods (camelCase, no dot) are intentionally NOT bypassed so domain
         * invariants (no physical deletes, append-only audit logs, immutable attendance/
         * timers, no self-approval, system-role protection) always remain enforced.
         */
        Gate::before(static function ($user, string $ability): ?bool {
            if (! $user instanceof User || ! $user->is_active) {
                return null;
            }

            if (! str_contains($ability, '.')) {
                return null;
            }

            return $user->isSuperAdmin() ? true : null;
        });
    }
}
