<?php

declare(strict_types=1);

namespace App\Actions\Employees;

use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Rbac\SuperAdminGuard;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeactivateEmployeeAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SuperAdminGuard $superAdminGuard,
    ) {}

    public function handle(Employee $employee, User $actor, ?string $reason = null): Employee
    {
        return DB::transaction(function () use ($employee, $actor, $reason): Employee {
            $lockedEmployee = Employee::query()
                ->with(['user', 'user.roles'])
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedEmployee->user_id === $actor->id) {
                throw new DomainException('You cannot deactivate your own account.');
            }

            if (! $lockedEmployee->is_active) {
                throw new DomainException('Employee is already deactivated.');
            }

            if ($lockedEmployee->user->isSuperAdmin()) {
                if (! $actor->isSuperAdmin()) {
                    throw new DomainException('Only an active Super Admin can deactivate a Super Admin account.');
                }

                $this->superAdminGuard->assertNotLastActiveSuperAdmin(
                    $lockedEmployee->user,
                    'Cannot deactivate the last active Super Admin account.',
                );
            }

            $now = now('UTC');

            $lockedEmployee->update([
                'is_active' => false,
                'deactivated_at' => $now,
            ]);

            $lockedEmployee->user->update([
                'is_active' => false,
                'deactivated_at' => $now,
            ]);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $lockedEmployee->user_id)
                    ->delete();
            }

            $this->auditLogger->log(
                event: 'employee.deactivated',
                auditable: $lockedEmployee,
                oldValues: ['is_active' => true],
                newValues: [
                    'is_active' => false,
                    'deactivated_at' => $now->toIso8601String(),
                    'reason' => $reason,
                ],
                actor: $actor,
            );

            return $lockedEmployee->fresh(['user.roles', 'department', 'manager.user']);
        });
    }
}
