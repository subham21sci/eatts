<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\CreateTaskAction;
use App\Actions\Tasks\DeleteTaskAction;
use App\Actions\Tasks\UpdateTaskAction;
use App\Enums\PermissionName;
use App\Enums\TaskCommentType;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\StoreTaskRequest;
use App\Http\Requests\Tasks\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskStatusHistory;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Task::class);

        /** @var User $user */
        $user = $request->user();
        $canViewAny = $user->can(PermissionName::TasksViewAny->value);
        $canCreateTasks = $user->can(PermissionName::TasksCreate->value);
        $employeeId = $user->employee()->value('id');

        $status = (string) $request->string('status');
        $priority = (string) $request->string('priority');
        $due = (string) $request->string('due');
        $projectFilter = $request->integer('project_id') ?: null;
        $includeCancelled = $request->boolean('include_cancelled');
        $view = (string) $request->string('view');

        if (! in_array($view, ['active', 'completed', 'cancelled', 'all'], true)) {
            $view = $includeCancelled ? 'all' : 'active';
        }

        $baseQuery = Task::query()
            ->when(! $canViewAny, function ($query) use ($user, $canCreateTasks, $employeeId): void {
                $query->where(function ($sub) use ($user, $canCreateTasks, $employeeId): void {
                    if ($employeeId !== null) {
                        $sub->whereHas('activeAssignments', fn ($aq) => $aq->where('employee_id', $employeeId));
                    }

                    if ($canCreateTasks) {
                        $method = $employeeId !== null ? 'orWhereHas' : 'whereHas';
                        $sub->{$method}('project', function ($pq) use ($user, $employeeId): void {
                            $pq->where('created_by', $user->id);

                            if ($employeeId !== null) {
                                $pq->orWhereHas('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                            }
                        });
                    } elseif ($employeeId === null) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            })
            ->when(in_array($priority, TaskPriority::values(), true), fn ($q) => $q->where('priority', $priority))
            ->when($due !== '', fn ($q) => $q->whereDate('due_date', '<=', $due))
            ->when($projectFilter !== null, fn ($q) => $q->where('project_id', $projectFilter));

        $statusCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $viewCounts = [
            'active' => (int) ($statusCounts[TaskStatus::Todo->value] ?? 0)
                + (int) ($statusCounts[TaskStatus::InProgress->value] ?? 0)
                + (int) ($statusCounts[TaskStatus::Blocked->value] ?? 0),
            'completed' => (int) ($statusCounts[TaskStatus::Completed->value] ?? 0),
            'cancelled' => (int) ($statusCounts[TaskStatus::Cancelled->value] ?? 0),
            'all' => (int) $statusCounts->sum(),
        ];

        $tasks = (clone $baseQuery)
            ->with([
                'project:id,code,name',
                'activeAssignments.employee:id,user_id,employee_code',
                'activeAssignments.employee.user:id,name',
            ])
            ->withExists([
                'statusHistories as was_reopened' => fn ($hq) => $hq
                    ->whereIn('from_status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])
                    ->whereNotIn('to_status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value]),
            ])
            ->when(
                in_array($status, TaskStatus::values(), true),
                fn ($q) => $q->where('status', $status),
                fn ($q) => match ($view) {
                    'completed' => $q->where('status', TaskStatus::Completed->value),
                    'cancelled' => $q->where('status', TaskStatus::Cancelled->value),
                    'all' => $q,
                    default => $q->whereIn('status', [
                        TaskStatus::Todo->value,
                        TaskStatus::InProgress->value,
                        TaskStatus::Blocked->value,
                    ]),
                },
            )
            ->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderBy('due_date')
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Task $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority->value,
                'status' => $task->status->value,
                'was_reopened' => (bool) $task->was_reopened,
                'estimated_hours' => $task->estimated_hours !== null ? (string) $task->estimated_hours : null,
                'due_date' => $task->due_date?->toDateString(),
                'project' => [
                    'id' => $task->project->id,
                    'code' => $task->project->code,
                    'name' => $task->project->name,
                ],
                'assignees' => $task->activeAssignments->map(fn ($a): array => [
                    'id' => $a->employee->id,
                    'employee_code' => $a->employee->employee_code,
                    'name' => $a->employee->user->name,
                ])->values()->all(),
            ]);

        $projectOptions = Project::query()
            ->when(! $canViewAny, function ($q) use ($user, $canCreateTasks, $employeeId): void {
                $q->where(function ($sub) use ($user, $canCreateTasks, $employeeId): void {
                    if ($canCreateTasks) {
                        $sub->where('created_by', $user->id);
                    }

                    if ($employeeId !== null) {
                        $method = $canCreateTasks ? 'orWhereHas' : 'whereHas';
                        $sub->{$method}('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                    } elseif (! $canCreateTasks) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            })
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Project $p): array => ['id' => $p->id, 'label' => "{$p->code} — {$p->name}"])
            ->values()
            ->all();

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'projects' => $projectOptions,
            'viewCounts' => $viewCounts,
            'filters' => [
                'view' => $view,
                'status' => $status,
                'priority' => $priority,
                'due' => $due,
                'project_id' => $projectFilter ? (string) $projectFilter : '',
                'include_cancelled' => $includeCancelled,
            ],
            'statuses' => array_map(fn (TaskStatus $s): array => ['value' => $s->value, 'label' => $s->label()], TaskStatus::cases()),
            'priorities' => array_map(fn (TaskPriority $p): array => ['value' => $p->value, 'label' => $p->label()], TaskPriority::cases()),
        ]);
    }

    public function create(Project $project): Response
    {
        Gate::authorize('createIn', [Task::class, $project]);

        $project->load([
            'activeMembers.employee:id,user_id,employee_code',
            'activeMembers.employee.user:id,name',
        ]);

        return Inertia::render('Tasks/Create', [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
            ],
            'members' => $project->activeMembers->map(fn ($member): array => [
                'id' => $member->employee_id,
                'label' => "{$member->employee->user->name} ({$member->employee->employee_code})",
            ])->values()->all(),
            'priorities' => array_map(fn (TaskPriority $p): array => ['value' => $p->value, 'label' => $p->label()], TaskPriority::cases()),
        ]);
    }

    public function store(
        StoreTaskRequest $request,
        Project $project,
        CreateTaskAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $task = $action->handle($project, $request->validated(), $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage())->withInput();
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Task created successfully.');
    }

    public function show(Request $request, Task $task, DeleteTaskAction $deleteTaskAction): Response
    {
        Gate::authorize('view', $task);

        /** @var User $viewer */
        $viewer = $request->user();

        $task->load([
            'project:id,code,name,status,created_by',
            'project.activeMembers.employee:id,user_id,employee_code',
            'project.activeMembers.employee.user:id,name',
            'creator:id,name',
            'activeAssignments.employee:id,user_id,employee_code',
            'activeAssignments.employee.user:id,name',
            'comments' => fn ($q) => $q->with('author:id,name')->latest('created_at'),
            'statusHistories' => fn ($q) => $q->with('changer:id,name')->orderByDesc('changed_at')->orderByDesc('id'),
        ]);

        $canCancel = $viewer->can('cancel', $task);
        $canReopen = $viewer->can('reopen', $task);
        $isClosed = in_array($task->status, [TaskStatus::Completed, TaskStatus::Cancelled], true);
        $wasReopened = $task->statusHistories->contains(
            static fn (TaskStatusHistory $history): bool => in_array($history->from_status, [TaskStatus::Completed, TaskStatus::Cancelled], true)
                && ! in_array($history->to_status, [TaskStatus::Completed, TaskStatus::Cancelled], true),
        );

        $availableStatuses = collect(TaskStatus::cases())
            ->filter(function (TaskStatus $status) use ($task, $canCancel, $canReopen, $isClosed): bool {
                if ($status === $task->status) {
                    return false;
                }

                if ($isClosed) {
                    return $canReopen && ! in_array($status, [TaskStatus::Completed, TaskStatus::Cancelled], true);
                }

                if ($status === TaskStatus::Cancelled) {
                    return $canCancel;
                }

                return true;
            })
            ->map(fn (TaskStatus $s): array => ['value' => $s->value, 'label' => $s->label()])
            ->values()
            ->all();

        return Inertia::render('Tasks/Show', [
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description,
                'priority' => $task->priority->value,
                'status' => $task->status->value,
                'was_reopened' => $wasReopened,
                'estimated_hours' => $task->estimated_hours !== null ? (string) $task->estimated_hours : null,
                'due_date' => $task->due_date?->toDateString(),
                'completed_at' => $task->completed_at?->toIso8601String(),
                'cancelled_at' => $task->cancelled_at?->toIso8601String(),
                'created_at' => $task->created_at?->toIso8601String(),
                'updated_at' => $task->updated_at?->toIso8601String(),
                'created_by_name' => $task->creator?->name,
                'project' => [
                    'id' => $task->project->id,
                    'code' => $task->project->code,
                    'name' => $task->project->name,
                    'status' => $task->project->status->value,
                ],
                'assignees' => $task->activeAssignments->map(fn ($a): array => [
                    'id' => $a->employee->id,
                    'employee_code' => $a->employee->employee_code,
                    'name' => $a->employee->user->name,
                ])->values()->all(),
                'comments' => $task->comments->map(fn (TaskComment $c): array => [
                    'id' => $c->id,
                    'comment_type' => $c->comment_type->value,
                    'body' => $c->body,
                    'author_name' => $c->author->name,
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values()->all(),
                'status_histories' => $task->statusHistories->map(fn (TaskStatusHistory $h): array => [
                    'id' => $h->id,
                    'from_status' => $h->from_status?->value,
                    'to_status' => $h->to_status->value,
                    'changed_by_name' => $h->changer->name,
                    'note' => $h->note,
                    'changed_at' => $h->changed_at->toIso8601String(),
                ])->values()->all(),
            ],
            'projectMembers' => $task->project->activeMembers->map(fn ($m): array => [
                'id' => $m->employee_id,
                'label' => "{$m->employee->user->name} ({$m->employee->employee_code})",
            ])->values()->all(),
            'availableStatuses' => $availableStatuses,
            'commentTypes' => array_map(
                fn (TaskCommentType $t): array => ['value' => $t->value, 'label' => $t->label()],
                TaskCommentType::cases(),
            ),
            'canUpdate' => $viewer->can('update', $task),
            'canAssign' => $viewer->can('assign', $task),
            'canUpdateStatus' => $viewer->can('updateStatus', $task) && $availableStatuses !== [],
            'canComment' => $viewer->can('comment', $task),
            'canDelete' => $viewer->can('delete', $task),
            'deleteBlockReason' => $viewer->can('delete', $task)
                ? $deleteTaskAction->blockReason($task)
                : null,
        ]);
    }

    public function edit(Task $task): Response
    {
        Gate::authorize('update', $task);

        $task->load('project:id,code,name');

        return Inertia::render('Tasks/Edit', [
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'description' => $task->description ?? '',
                'priority' => $task->priority->value,
                'estimated_hours' => $task->estimated_hours !== null ? (string) $task->estimated_hours : '',
                'due_date' => $task->due_date?->toDateString() ?? '',
                'project' => [
                    'id' => $task->project->id,
                    'code' => $task->project->code,
                    'name' => $task->project->name,
                ],
            ],
            'priorities' => array_map(fn (TaskPriority $p): array => ['value' => $p->value, 'label' => $p->label()], TaskPriority::cases()),
        ]);
    }

    public function update(
        UpdateTaskRequest $request,
        Task $task,
        UpdateTaskAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $action->handle($task, $request->validated(), $actor);

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Task updated successfully.');
    }

    public function destroy(
        Request $request,
        Task $task,
        DeleteTaskAction $action,
    ): RedirectResponse {
        Gate::authorize('delete', $task);

        /** @var User $actor */
        $actor = $request->user();
        $title = $task->title;

        try {
            $projectId = $action->handle($task, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('projects.show', $projectId)
            ->with('success', "Task \"{$title}\" deleted.");
    }
}
