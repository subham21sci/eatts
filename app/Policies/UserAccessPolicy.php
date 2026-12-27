<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\User;

class UserAccessPolicy
{
    public function viewAccessAny(User $actor): bool
    {
        return $actor->can(PermissionName::UserAccessView->value);
    }

    public function viewAccess(User $actor, User $target): bool
    {
        return $actor->can(PermissionName::UserAccessView->value);
    }

    public function manageAccess(User $actor, User $target): bool
    {
        return $actor->can(PermissionName::UserAccessManage->value);
    }
}
