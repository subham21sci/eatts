<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use DomainException;
use Illuminate\Support\Facades\DB;

class SyncTaskAssignmentsAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  list<int>  $assigneeIds
     */
    public function handle(Task $task, array $assigneeIds, User $actor): Task
    {
        return DB::transaction(function () use ($task, $assigneeIds, $actor): Task {
            $lockedTask = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            $targetIds = array_values(array_unique(array_map('intval', $assigneeIds)));

            if ($targetIds !== []) {
                $activeMemberIds = ProjectMember::query()
                    ->where('project_id', $lockedTask->project_id)
                    ->active()
                    ->whereIn('employee_id', $targetIds)
                    ->pluck('employee_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();

                $nonMembers = array_diff($targetIds, $activeMemberIds);

                if ($nonMembers !== []) {
                    throw new DomainException('Only active project members can be assigned to tasks in this project.');
                }
            }

            $existingActive = TaskAssignment::query()
                ->where('task_id', $lockedTask->id)
                ->active()
                ->lockForUpdate()
                ->get();

            $existingIds = $existingActive->pluck('employee_id')->map(fn ($id): int => (int) $id)->all();
            $toRemove = array_diff($existingIds, $targetIds);
            $toAdd = array_diff($targetIds, $existingIds);
            $nowUtc = now('UTC');

            if ($toRemove !== []) {
                TaskAssignment::query()
                    ->where('task_id', $lockedTask->id)
                    ->active()
                    ->whereIn('employee_id', $toRemove)
                    ->update([
                        'unassigned_at' => $nowUtc,
                        'active_flag' => null,
                        'updated_at' => $nowUtc,
                    ]);
            }

            foreach ($toAdd as $employeeId) {
                TaskAssignment::create([
                    'task_id' => $lockedTask->id,
                    'employee_id' => $employeeId,
                    'assigned_by' => $actor->id,
                    'assigned_at' => $nowUtc,
                    'active_flag' => 1,
                ]);
            }

            $this->auditLogger->log(
                event: 'task.assignments_updated',
                auditable: $lockedTask,
                oldValues: ['assignee_ids' => $existingIds],
                newValues: ['assignee_ids' => $targetIds],
                actor: $actor,
            );

            $dispatcher = app(DailyWorkReportEventDispatcher::class);
            foreach ($toAdd as $employeeId) {
                $dispatcher->refreshForEmployee($employeeId, $nowUtc);
            }

            return $lockedTask->fresh(['activeAssignments.employee.user']);
        });
    }
}
