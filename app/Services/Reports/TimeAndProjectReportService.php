<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\PermissionName;
use App\Enums\TaskStatus;
use App\Enums\TaskTimerStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TimeAndProjectReportService
{
    /**
     * @param  array{from?: string|null, to?: string|null, employee_id?: int|null, project_id?: int|null}  $filters
     * @return Builder<TaskTimeSession>
     */
    public function stoppedSessionsQuery(User $viewer, array $filters): Builder
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $viewerEmployeeId = $viewer->employee()->value('id');

        return TaskTimeSession::query()
            ->where('status', TaskTimerStatus::Stopped->value)
            ->when(! $canViewAny, function (Builder $query) use ($viewer, $viewerEmployeeId): void {
                $query->where(function (Builder $sub) use ($viewer, $viewerEmployeeId): void {
                    if ($viewerEmployeeId !== null) {
                        $sub->where('employee_id', $viewerEmployeeId);
                    }

                    $method = $viewerEmployeeId !== null ? 'orWhereHas' : 'whereHas';
                    $sub->{$method}('task.project', function (Builder $pq) use ($viewer, $viewerEmployeeId): void {
                        $pq->where('created_by', $viewer->id);

                        if ($viewerEmployeeId !== null) {
                            $pq->orWhereHas('activeMembers', fn (Builder $mq) => $mq->where('employee_id', $viewerEmployeeId));
                        }
                    });
                });
            })
            ->when(! empty($filters['employee_id']), fn (Builder $q) => $q->where('employee_id', (int) $filters['employee_id']))
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->whereHas('task', fn (Builder $tq) => $tq->where('project_id', (int) $filters['project_id'])))
            ->when(! empty($filters['from']), fn (Builder $q) => $q->whereDate('work_date', '>=', (string) $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $q) => $q->whereDate('work_date', '<=', (string) $filters['to']));
    }

    /**
     * @param  array{from?: string|null, to?: string|null, employee_id?: int|null, project_id?: int|null}  $filters
     * @return array{
     *     employeeRows: list<array<string, mixed>>,
     *     taskRows: list<array<string, mixed>>,
     *     dailySummary: list<array<string, mixed>>,
     *     weeklySummary: list<array<string, mixed>>,
     * }
     */
    public function buildTimeReport(User $viewer, array $filters): array
    {
        /** @var Collection<int, TaskTimeSession> $sessions */
        $sessions = $this->stoppedSessionsQuery($viewer, $filters)
            ->with([
                'employee:id,user_id,employee_code',
                'employee.user:id,name',
                'task:id,project_id,title,estimated_hours,status',
                'task.project:id,code,name',
                'task.activeAssignments.employee:id,user_id,employee_code',
                'task.activeAssignments.employee.user:id,name',
            ])
            ->orderByDesc('work_date')
            ->get();

        $employeeRows = $sessions
            ->groupBy(fn (TaskTimeSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}|{$s->task_id}")
            ->map(function (Collection $group): array {
                /** @var TaskTimeSession $first */
                $first = $group->first();

                return [
                    'employee_code' => $first->employee->employee_code,
                    'employee_name' => $first->employee->user->name,
                    'work_date' => $first->work_date->toDateString(),
                    'project_code' => $first->task->project->code,
                    'project_name' => $first->task->project->name,
                    'task_title' => $first->task->title,
                    'sessions_count' => $group->count(),
                    'total_seconds' => (int) $group->sum('total_duration_seconds'),
                ];
            })
            ->values()
            ->all();

        $taskRows = $sessions
            ->groupBy('task_id')
            ->map(function (Collection $group): array {
                /** @var TaskTimeSession $first */
                $first = $group->first();
                $actualSeconds = (int) $group->sum('total_duration_seconds');
                $actualHours = round($actualSeconds / 3600, 2);
                $estimatedHours = $first->task->estimated_hours !== null ? (float) $first->task->estimated_hours : null;

                return [
                    'task_id' => $first->task_id,
                    'project_code' => $first->task->project->code,
                    'task_title' => $first->task->title,
                    'assignees' => $first->task->activeAssignments->map(fn ($a): string => $a->employee->user->name)->values()->all(),
                    'estimated_hours' => $estimatedHours,
                    'actual_seconds' => $actualSeconds,
                    'actual_hours' => $actualHours,
                    'remaining_hours' => $estimatedHours !== null ? round($estimatedHours - $actualHours, 2) : null,
                ];
            })
            ->sortByDesc('actual_seconds')
            ->values()
            ->all();

        $dailySummary = $sessions
            ->groupBy(fn (TaskTimeSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}")
            ->map(function (Collection $group): array {
                /** @var TaskTimeSession $first */
                $first = $group->first();

                return [
                    'employee_name' => $first->employee->user->name,
                    'employee_code' => $first->employee->employee_code,
                    'period' => $first->work_date->toDateString(),
                    'tasks_count' => $group->pluck('task_id')->unique()->count(),
                    'total_seconds' => (int) $group->sum('total_duration_seconds'),
                ];
            })
            ->values()
            ->all();

        $weeklySummary = $sessions
            ->groupBy(function (TaskTimeSession $s): string {
                $week = CarbonImmutable::parse($s->work_date->toDateString())->format('o-\WW');

                return "{$s->employee_id}|{$week}";
            })
            ->map(function (Collection $group): array {
                /** @var TaskTimeSession $first */
                $first = $group->first();
                $week = CarbonImmutable::parse($first->work_date->toDateString())->format('o-\WW');

                return [
                    'employee_name' => $first->employee->user->name,
                    'employee_code' => $first->employee->employee_code,
                    'period' => $week,
                    'tasks_count' => $group->pluck('task_id')->unique()->count(),
                    'total_seconds' => (int) $group->sum('total_duration_seconds'),
                ];
            })
            ->values()
            ->all();

        return compact('employeeRows', 'taskRows', 'dailySummary', 'weeklySummary');
    }

    /**
     * @param  array{from?: string|null, to?: string|null, project_id?: int|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function buildProjectReport(User $viewer, array $filters): array
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $viewerEmployeeId = $viewer->employee()->value('id');

        $projects = Project::query()
            ->when(! $canViewAny, function (Builder $query) use ($viewer, $viewerEmployeeId): void {
                $query->where(function (Builder $sub) use ($viewer, $viewerEmployeeId): void {
                    $sub->where('created_by', $viewer->id);

                    if ($viewerEmployeeId !== null) {
                        $sub->orWhereHas('activeMembers', fn (Builder $mq) => $mq->where('employee_id', $viewerEmployeeId));
                    }
                });
            })
            ->when(! empty($filters['project_id']), fn (Builder $q) => $q->whereKey((int) $filters['project_id']))
            ->withCount([
                'tasks as total_tasks',
                'tasks as completed_tasks' => fn (Builder $q) => $q->where('status', TaskStatus::Completed->value),
                'tasks as pending_tasks' => fn (Builder $q) => $q->whereIn('status', [
                    TaskStatus::Todo->value,
                    TaskStatus::InProgress->value,
                    TaskStatus::Blocked->value,
                ]),
            ])
            ->orderBy('code')
            ->get();

        $projectIds = $projects->pluck('id')->all();

        $estimatedByProject = Task::query()
            ->whereIn('project_id', $projectIds)
            ->selectRaw('project_id, COALESCE(SUM(estimated_hours), 0) as total_estimated')
            ->groupBy('project_id')
            ->pluck('total_estimated', 'project_id');

        $trackedByProject = TaskTimeSession::query()
            ->join('tasks', 'tasks.id', '=', 'task_time_sessions.task_id')
            ->whereIn('tasks.project_id', $projectIds)
            ->where('task_time_sessions.status', TaskTimerStatus::Stopped->value)
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('task_time_sessions.work_date', '>=', (string) $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('task_time_sessions.work_date', '<=', (string) $filters['to']))
            ->selectRaw('tasks.project_id as project_id, COALESCE(SUM(task_time_sessions.total_duration_seconds), 0) as total_seconds')
            ->groupBy('tasks.project_id')
            ->pluck('total_seconds', 'project_id');

        return $projects->map(function (Project $project) use ($estimatedByProject, $trackedByProject): array {
            $actualSeconds = (int) ($trackedByProject[$project->id] ?? 0);

            return [
                'project_id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status->value,
                'total_tasks' => (int) $project->total_tasks,
                'completed_tasks' => (int) $project->completed_tasks,
                'pending_tasks' => (int) $project->pending_tasks,
                'estimated_hours' => round((float) ($estimatedByProject[$project->id] ?? 0), 2),
                'actual_seconds' => $actualSeconds,
                'actual_hours' => round($actualSeconds / 3600, 2),
            ];
        })->values()->all();
    }
}
