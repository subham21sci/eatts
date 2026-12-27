<?php

declare(strict_types=1);

namespace App\Http\Controllers\TimeTracking;

use App\Enums\PermissionName;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskTimerStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TimeTrackingController extends Controller
{
    public function index(Request $request, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('viewOwn', TaskTimeSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        $serverNow = now('UTC');
        $todayWorkDate = $calculator->workDateFor($serverNow);

        $activeSession = TaskTimeSession::query()
            ->with(['task:id,project_id,title,status,priority', 'task.project:id,code,name,status'])
            ->where('employee_id', $employee->id)
            ->active()
            ->first();

        $trackableTasks = Task::query()
            ->with('project:id,code,name,status')
            ->whereHas('activeAssignments', fn ($q) => $q->where('employee_id', $employee->id))
            ->whereHas('project', fn ($q) => $q->where('status', '!=', ProjectStatus::Archived->value))
            ->whereIn('status', [TaskStatus::Todo->value, TaskStatus::InProgress->value])
            ->orderBy('title')
            ->get(['id', 'project_id', 'title', 'status', 'priority'])
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'project' => [
                    'id' => $task->project->id,
                    'code' => $task->project->code,
                    'name' => $task->project->name,
                ],
            ])
            ->values()
            ->all();

        $recentSessions = TaskTimeSession::query()
            ->with(['task:id,project_id,title', 'task.project:id,code,name'])
            ->where('employee_id', $employee->id)
            ->latest('started_at')
            ->limit(25)
            ->get()
            ->map(fn (TaskTimeSession $session): array => [
                'id' => $session->id,
                'work_date' => $session->work_date->toDateString(),
                'status' => $session->status->value,
                'started_at' => $session->started_at->toIso8601String(),
                'ended_at' => $session->ended_at?->toIso8601String(),
                'duration_seconds' => $session->computedDurationSeconds($serverNow),
                'task' => [
                    'id' => $session->task->id,
                    'title' => $session->task->title,
                ],
                'project' => [
                    'id' => $session->task->project->id,
                    'code' => $session->task->project->code,
                    'name' => $session->task->project->name,
                ],
            ])
            ->values()
            ->all();

        $todayStoppedSeconds = (int) TaskTimeSession::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $todayWorkDate)
            ->where('status', TaskTimerStatus::Stopped->value)
            ->sum('total_duration_seconds');

        $todayActiveSeconds = $activeSession !== null && $activeSession->work_date->toDateString() === $todayWorkDate
            ? $activeSession->computedDurationSeconds($serverNow)
            : 0;

        return Inertia::render('TimeTracking/Index', [
            'serverUtcNow' => $serverNow->toIso8601String(),
            'todayWorkDate' => $todayWorkDate,
            'todayTotalSeconds' => $todayStoppedSeconds + $todayActiveSeconds,
            'activeSession' => $activeSession !== null ? [
                'id' => $activeSession->id,
                'work_date' => $activeSession->work_date->toDateString(),
                'status' => $activeSession->status->value,
                'started_at' => $activeSession->started_at->toIso8601String(),
                'accumulated_seconds' => $activeSession->accumulated_seconds,
                'current_segment_started_at' => $activeSession->current_segment_started_at?->toIso8601String(),
                'computed_duration_seconds' => $activeSession->computedDurationSeconds($serverNow),
                'task' => [
                    'id' => $activeSession->task->id,
                    'title' => $activeSession->task->title,
                    'status' => $activeSession->task->status->value,
                ],
                'project' => [
                    'id' => $activeSession->task->project->id,
                    'code' => $activeSession->task->project->code,
                    'name' => $activeSession->task->project->name,
                ],
            ] : null,
            'trackableTasks' => $trackableTasks,
            'recentSessions' => $recentSessions,
        ]);
    }

    public function history(Request $request): Response
    {
        Gate::authorize('viewHistory', TaskTimeSession::class);

        /** @var User $user */
        $user = $request->user();
        $canViewAny = $user->can(PermissionName::TimeTrackingViewAny->value);
        $employeeId = $user->employee()->value('id');
        $serverNow = now('UTC');

        $employeeFilter = $request->integer('employee_id') ?: null;
        $projectFilter = $request->integer('project_id') ?: null;
        $taskFilter = $request->integer('task_id') ?: null;
        $from = (string) $request->string('from');
        $to = (string) $request->string('to');

        $baseQuery = TaskTimeSession::query()
            ->when(! $canViewAny, function ($query) use ($user, $employeeId): void {
                $query->where(function ($sub) use ($user, $employeeId): void {
                    if ($employeeId !== null) {
                        $sub->where('employee_id', $employeeId);
                    }

                    $method = $employeeId !== null ? 'orWhereHas' : 'whereHas';
                    $sub->{$method}('task.project', function ($pq) use ($user, $employeeId): void {
                        $pq->where('created_by', $user->id);

                        if ($employeeId !== null) {
                            $pq->orWhereHas('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                        }
                    });
                });
            })
            ->when($employeeFilter !== null, fn ($q) => $q->where('employee_id', $employeeFilter))
            ->when($projectFilter !== null, fn ($q) => $q->whereHas('task', fn ($tq) => $tq->where('project_id', $projectFilter)))
            ->when($taskFilter !== null, fn ($q) => $q->where('task_id', $taskFilter))
            ->when($from !== '', fn ($q) => $q->whereDate('work_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('work_date', '<=', $to));

        $sessions = (clone $baseQuery)
            ->with([
                'employee:id,user_id,employee_code',
                'employee.user:id,name',
                'task:id,project_id,title',
                'task.project:id,code,name',
            ])
            ->latest('started_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (TaskTimeSession $session): array => [
                'id' => $session->id,
                'work_date' => $session->work_date->toDateString(),
                'status' => $session->status->value,
                'started_at' => $session->started_at->toIso8601String(),
                'ended_at' => $session->ended_at?->toIso8601String(),
                'duration_seconds' => $session->computedDurationSeconds($serverNow),
                'employee' => [
                    'id' => $session->employee->id,
                    'employee_code' => $session->employee->employee_code,
                    'name' => $session->employee->user->name,
                ],
                'task' => [
                    'id' => $session->task->id,
                    'title' => $session->task->title,
                ],
                'project' => [
                    'id' => $session->task->project->id,
                    'code' => $session->task->project->code,
                    'name' => $session->task->project->name,
                ],
            ]);

        $taskSummaries = (clone $baseQuery)
            ->selectRaw('task_id, COUNT(*) as session_count, SUM(total_duration_seconds) as finalized_seconds')
            ->groupBy('task_id')
            ->with(['task:id,project_id,title', 'task.project:id,code,name'])
            ->orderByDesc('finalized_seconds')
            ->limit(15)
            ->get()
            ->map(fn ($row): array => [
                'task_id' => $row->task_id,
                'task_title' => $row->task->title,
                'project_code' => $row->task->project->code,
                'session_count' => (int) $row->session_count,
                'finalized_seconds' => (int) $row->finalized_seconds,
            ])
            ->values()
            ->all();

        $employees = Employee::query()
            ->with('user:id,name')
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'employee_code'])
            ->map(fn (Employee $emp): array => [
                'id' => $emp->id,
                'label' => "{$emp->user->name} ({$emp->employee_code})",
            ])->values()->all();

        $projects = Project::query()
            ->when(! $canViewAny, function ($q) use ($user, $employeeId): void {
                $q->where(function ($sub) use ($user, $employeeId): void {
                    $sub->where('created_by', $user->id);

                    if ($employeeId !== null) {
                        $sub->orWhereHas('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                    }
                });
            })
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Project $p): array => [
                'id' => $p->id,
                'label' => "{$p->code} — {$p->name}",
            ])->values()->all();

        $tasks = Task::query()
            ->when($projectFilter !== null, fn ($q) => $q->where('project_id', $projectFilter))
            ->when(! $canViewAny, function ($q) use ($user, $employeeId): void {
                $q->whereHas('project', function ($pq) use ($user, $employeeId): void {
                    $pq->where('created_by', $user->id);

                    if ($employeeId !== null) {
                        $pq->orWhereHas('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                    }
                });
            })
            ->orderBy('title')
            ->get(['id', 'title'])
            ->map(fn (Task $t): array => ['id' => $t->id, 'label' => $t->title])
            ->values()
            ->all();

        return Inertia::render('TimeTracking/History', [
            'sessions' => $sessions,
            'taskSummaries' => $taskSummaries,
            'employees' => $employees,
            'projects' => $projects,
            'tasks' => $tasks,
            'filters' => [
                'employee_id' => $employeeFilter ? (string) $employeeFilter : '',
                'project_id' => $projectFilter ? (string) $projectFilter : '',
                'task_id' => $taskFilter ? (string) $taskFilter : '',
                'from' => $from,
                'to' => $to,
            ],
        ]);
    }
}
