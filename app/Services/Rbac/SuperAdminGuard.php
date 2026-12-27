<?php

declare(strict_types=1);

namespace App\Services\Rbac;

use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class SuperAdminGuard
{
    /**
     * Lock active Super Admin role holders inside the current transaction and
     * prevent removing or deactivating the last active Super Admin account.
     */
    public function assertNotLastActiveSuperAdmin(
        User $targetUser,
        string $message = 'Cannot remove or deactivate the last active Super Admin account.',
    ): void {
        /** @var Role|null $superAdminRole */
        $superAdminRole = Role::query()
            ->where('name', Role::SUPER_ADMIN)
            ->where('guard_name', 'web')
            ->first();

        if ($superAdminRole === null || ! $superAdminRole->isActive()) {
            return;
        }

        $activeSuperAdminUserIds = DB::table('model_has_roles')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.role_id', $superAdminRole->id)
            ->where('model_has_roles.model_type', $targetUser->getMorphClass())
            ->where('users.is_active', true)
            ->orderBy('users.id')
            ->lockForUpdate()
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if (count($activeSuperAdminUserIds) <= 1 && in_array($targetUser->id, $activeSuperAdminUserIds, true)) {
            throw new DomainException($message);
        }
    }
}
