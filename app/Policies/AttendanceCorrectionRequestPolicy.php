<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CorrectionStatus;
use App\Enums\PermissionName;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use App\Models\User;

class AttendanceCorrectionRequestPolicy
{
    public function viewQueue(User $user): bool
    {
        return $user->can(PermissionName::AttendanceCorrectionsReviewAny->value)
            || $user->can(PermissionName::AttendanceCorrectionsReviewTeam->value);
    }

    public function requestFor(User $user, AttendanceSession $session): bool
    {
        if (! $user->can(PermissionName::AttendanceCorrectionsRequest->value)) {
            return false;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        return $viewerEmployeeId !== null
            && $session->employee_id === $viewerEmployeeId
            && $session->clocked_out_at !== null;
    }

    public function view(User $user, AttendanceCorrectionRequest $request): bool
    {
        if ($user->can(PermissionName::AttendanceCorrectionsReviewAny->value)) {
            return true;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        if ($viewerEmployeeId !== null && $request->employee_id === $viewerEmployeeId) {
            return true;
        }

        if ($user->can(PermissionName::AttendanceCorrectionsReviewTeam->value) && $viewerEmployeeId !== null) {
            $request->loadMissing('employee:id,manager_id');

            return $request->employee->manager_id === $viewerEmployeeId;
        }

        return false;
    }

    public function review(User $user, AttendanceCorrectionRequest $request): bool
    {
        if ($request->status !== CorrectionStatus::Pending) {
            return false;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        // Nobody can approve or reject their own correction request.
        if ($viewerEmployeeId !== null && $request->employee_id === $viewerEmployeeId) {
            return false;
        }

        if ($user->can(PermissionName::AttendanceCorrectionsReviewAny->value)) {
            return true;
        }

        if ($user->can(PermissionName::AttendanceCorrectionsReviewTeam->value) && $viewerEmployeeId !== null) {
            $request->loadMissing('employee:id,manager_id');

            return $request->employee->manager_id === $viewerEmployeeId;
        }

        return false;
    }

    public function update(User $user, AttendanceCorrectionRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, AttendanceCorrectionRequest $request): bool
    {
        return false;
    }
}
