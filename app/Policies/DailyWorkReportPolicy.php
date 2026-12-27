<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DailyReportStatus;
use App\Enums\PermissionName;
use App\Models\DailyWorkReport;
use App\Models\User;

class DailyWorkReportPolicy
{
    public function viewOwn(User $user): bool
    {
        return $user->can(PermissionName::DailyReportsManageOwn->value)
            && $user->employee()->exists();
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::DailyReportsManageOwn->value)
            && $user->employee()->active()->exists();
    }

    public function viewQueue(User $user): bool
    {
        return $user->can(PermissionName::DailyReportsReviewAny->value)
            || $user->can(PermissionName::DailyReportsReviewTeam->value);
    }

    public function view(User $user, DailyWorkReport $report): bool
    {
        if ($user->can(PermissionName::DailyReportsReviewAny->value)) {
            return true;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        if ($viewerEmployeeId !== null && $report->employee_id === $viewerEmployeeId) {
            return true;
        }

        if ($user->can(PermissionName::DailyReportsReviewTeam->value) && $viewerEmployeeId !== null) {
            $report->loadMissing('employee:id,manager_id');

            return $report->employee->manager_id === $viewerEmployeeId;
        }

        return false;
    }

    public function update(User $user, DailyWorkReport $report): bool
    {
        $viewerEmployeeId = $user->employee()->value('id');

        return $viewerEmployeeId !== null
            && $report->employee_id === $viewerEmployeeId
            && $report->isEditable();
    }

    public function submit(User $user, DailyWorkReport $report): bool
    {
        return $this->update($user, $report);
    }

    public function review(User $user, DailyWorkReport $report): bool
    {
        if ($report->status !== DailyReportStatus::Submitted) {
            return false;
        }

        $viewerEmployeeId = $user->employee()->value('id');

        // Nobody can approve or request changes on their own report.
        if ($viewerEmployeeId !== null && $report->employee_id === $viewerEmployeeId) {
            return false;
        }

        if ($user->can(PermissionName::DailyReportsReviewAny->value)) {
            return true;
        }

        if ($user->can(PermissionName::DailyReportsReviewTeam->value) && $viewerEmployeeId !== null) {
            $report->loadMissing('employee:id,manager_id');

            return $report->employee->manager_id === $viewerEmployeeId;
        }

        return false;
    }

    public function delete(User $user, DailyWorkReport $report): bool
    {
        return false;
    }
}
