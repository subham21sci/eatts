<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

#[Signature('app:bootstrap-super-admin {--force : Confirm assignment explicitly when running non-interactively}')]
#[Description('Safely assign the protected super_admin role to the designated bootstrap account')]
class BootstrapSuperAdminCommand extends Command
{
    public const string DESIGNATED_EMAIL = 'superadmin@subhamsci.in';

    public function handle(AuditLogger $auditLogger): int
    {
        /** @var Role|null $superAdminRole */
        $superAdminRole = Role::query()
            ->where('name', Role::SUPER_ADMIN)
            ->where('guard_name', 'web')
            ->first();

        if ($superAdminRole === null) {
            $this->error('The protected "super_admin" role (guard: web) does not exist. Run migrations/seeders first.');

            return self::FAILURE;
        }

        if (! $superAdminRole->isActive() || ! $superAdminRole->is_system) {
            $this->error('The "super_admin" role must be active and marked as a system role before bootstrapping.');

            return self::FAILURE;
        }

        $matchingUsers = User::query()
            ->with('roles:id,name,display_name,is_active')
            ->whereRaw('LOWER(email) = ?', [self::DESIGNATED_EMAIL])
            ->get();

        if ($matchingUsers->isEmpty()) {
            $this->error(sprintf(
                'Bootstrap aborted: no user account exists for the designated email "%s". Create this account via the secure account-management process first, then re-run this command. No other account was modified.',
                self::DESIGNATED_EMAIL,
            ));

            return self::FAILURE;
        }

        if ($matchingUsers->count() > 1) {
            $this->error(sprintf(
                'Bootstrap aborted: %d user accounts match "%s". The email must uniquely identify exactly one account.',
                $matchingUsers->count(),
                self::DESIGNATED_EMAIL,
            ));

            return self::FAILURE;
        }

        /** @var User $targetUser */
        $targetUser = $matchingUsers->first();

        if (! $targetUser->is_active) {
            $this->error(sprintf(
                'Bootstrap aborted: account "%s" (ID: %d) is inactive. Activate the account through an authorized workflow before bootstrapping.',
                $targetUser->email,
                $targetUser->id,
            ));

            return self::FAILURE;
        }

        $existingRoleNames = $targetUser->roles->pluck('name')->sort()->values()->all();

        $this->table(
            ['Field', 'Value'],
            [
                ['User ID', (string) $targetUser->id],
                ['Name', $targetUser->name],
                ['Email', $targetUser->email],
                ['Account Active', $targetUser->is_active ? 'Yes' : 'No'],
                ['Existing Roles', $existingRoleNames === [] ? '(none)' : implode(', ', $existingRoleNames)],
                ['Target Role', Role::SUPER_ADMIN.' (web)'],
            ],
        );

        $alreadyAssigned = $targetUser->roles()
            ->whereKey($superAdminRole->id)
            ->exists();

        if ($alreadyAssigned) {
            $this->info('The designated account already holds the protected "super_admin" role. No changes made.');

            return self::SUCCESS;
        }

        if ($this->input->isInteractive()) {
            if (! $this->confirm('Assign the protected "super_admin" role to this account while preserving existing roles?', false)) {
                $this->warn('Bootstrap cancelled by operator. No changes made.');

                return self::FAILURE;
            }
        } elseif (! $this->option('force')) {
            $this->error('Bootstrap aborted: non-interactive execution requires explicit confirmation via the --force option. No changes made.');

            return self::FAILURE;
        }

        $outcome = DB::transaction(function () use ($targetUser, $superAdminRole, $auditLogger): string {
            /** @var User|null $lockedUser */
            $lockedUser = User::query()
                ->with('roles:id,name,is_active')
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->first();

            if ($lockedUser === null || ! $lockedUser->is_active) {
                return 'inactive_or_missing';
            }

            if ($lockedUser->roles()->whereKey($superAdminRole->id)->exists()) {
                return 'already_assigned';
            }

            $previousRoles = $lockedUser->roles->pluck('name')->sort()->values()->all();

            $lockedUser->roles()->syncWithoutDetaching([$superAdminRole->id]);
            $lockedUser->unsetRelation('roles');

            $updatedRoles = $lockedUser->roles()->pluck('name')->sort()->values()->all();

            $auditLogger->log(
                event: 'user_access.super_admin_bootstrapped',
                auditable: $lockedUser,
                oldValues: ['roles' => $previousRoles],
                newValues: [
                    'roles' => $updatedRoles,
                    'bootstrapped_role' => Role::SUPER_ADMIN,
                    'actor_kind' => 'system_cli',
                    'source' => 'artisan:app:bootstrap-super-admin',
                ],
                actor: null,
            );

            DB::afterCommit(static function (): void {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            });

            return 'assigned';
        });

        if ($outcome === 'inactive_or_missing') {
            $this->error('Bootstrap aborted: target account became inactive or unavailable during transaction.');

            return self::FAILURE;
        }

        if ($outcome === 'already_assigned') {
            $this->info('The designated account already holds the protected "super_admin" role. No changes made.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Successfully assigned "%s" to "%s" (ID: %d). Existing roles were preserved and the permission cache was invalidated.',
            Role::SUPER_ADMIN,
            $targetUser->email,
            $targetUser->id,
        ));

        return self::SUCCESS;
    }
}
