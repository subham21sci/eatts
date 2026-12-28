<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Actions\Projects\CreateProjectAction;
use App\Actions\Projects\DeleteProjectAction;
use App\Actions\Projects\UpdateProjectAction;
use App\Enums\PermissionName;
use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Project::class);

        /** @var User $user */
        $user = $request->user();
        $canViewAny = $user->can(PermissionName::ProjectsViewAny->value);
        $employeeId = $user->employee()->value('id');

        $search = trim((string) $request->string('search'));
        $status = (string) $request->string('status');
        $includeArchived = $request->boolean('include_archived');

        $projects = Project::query()
            ->withCount([
                'activeMembers as members_count',
                'tasks as total_tasks_count',
                'tasks as open_tasks_count' => fn ($q) => $q->whereIn('status', [
                    TaskStatus::Todo->value,
                    TaskStatus::InProgress->value,
                    TaskStatus::Blocked->value,
                ]),
                'tasks as completed_tasks_count' => fn ($q) => $q->where('status', TaskStatus::Completed->value),
            ])
            ->when(! $canViewAny, function ($query) use ($user, $employeeId): void {
                $query->where(function ($sub) use ($user, $employeeId): void {
                    if ($user->can(PermissionName::ProjectsCreate->value)) {
                        $sub->where('created_by', $user->id);
                    }

                    if ($employeeId !== null) {
                        $method = $user->can(PermissionName::ProjectsCreate->value) ? 'orWhereHas' : 'whereHas';
                        $sub->{$method}('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                    } elseif (! $user->can(PermissionName::ProjectsCreate->value)) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            })
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('client_name', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($status, ProjectStatus::values(), true),
                fn ($q) => $q->where('status', $status),
                fn ($q) => $includeArchived ? $q : $q->notArchived(),
            )
            ->latest('updated_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Project $project): array => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'client_name' => $project->client_name,
                'status' => $project->status->value,
                'starts_on' => $project->starts_on?->toDateString(),
                'due_on' => $project->due_on?->toDateString(),
                'members_count' => $project->members_count,
                'total_tasks_count' => $project->total_tasks_count,
                'open_tasks_count' => $project->open_tasks_count,
                'completed_tasks_count' => $project->completed_tasks_count,
            ]);

        return Inertia::render('Projects/Index', [
            'projects' => $projects,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'include_archived' => $includeArchived,
            ],
            'statuses' => array_map(
                fn (ProjectStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                ProjectStatus::cases(),
            ),
            'canCreate' => $user->can('create', Project::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Project::class);

        return Inertia::render('Projects/Create', [
            'statuses' => array_map(
                fn (ProjectStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                ProjectStatus::cases(),
            ),
        ]);
    }

    public function store(StoreProjectRequest $request, CreateProjectAction $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $project = $action->handle($request->validated(), $actor);

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Project {$project->code} created successfully.");
    }

    public function show(Request $request, Project $project, DeleteProjectAction $deleteProjectAction): Response
    {
        Gate::authorize('view', $project);

        /** @var User $viewer */
        $viewer = $request->user();
        $viewerEmployeeId = $viewer->employee()->value('id');
        $canManage = $viewer->can('update', $project);

        $project->load([
            'creator:id,name',
            'activeMembers' => fn ($q) => $q->with([
                'employee:id,user_id,employee_code,job_title,is_active',
                'employee.user:id,name,email',
            ])->orderBy('joined_at'),
        ]);

        $taskView = (string) $request->string('task_view');
        if (! in_array($taskView, ['active', 'completed', 'cancelled', 'all'], true)) {
            $taskView = 'active';
        }

        $tasksQuery = Task::query()
            ->where('project_id', $project->id)
            ->with([
                'activeAssignments.employee:id,user_id,employee_code',
                'activeAssignments.employee.user:id,name',
            ])
            ->withExists([
                'statusHistories as was_reopened' => fn ($hq) => $hq
                    ->whereIn('from_status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value])
                    ->whereNotIn('to_status', [TaskStatus::Completed->value, TaskStatus::Cancelled->value]),
            ])
            ->when(! $canManage, function ($q) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId !== null) {
                    $q->whereHas('activeAssignments', fn ($aq) => $aq->where('employee_id', $viewerEmployeeId));
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when($taskView !== 'all', fn ($q) => match ($taskView) {
                'completed' => $q->where('status', TaskStatus::Completed->value),
                'cancelled' => $q->where('status', TaskStatus::Cancelled->value),
                default => $q->whereIn('status', [
                    TaskStatus::Todo->value,
                    TaskStatus::InProgress->value,
                    TaskStatus::Blocked->value,
                ]),
            })
            ->latest('updated_at');

        $tasks = $tasksQuery->get()->map(fn (Task $task): array => [
            'id' => $task->id,
            'title' => $task->title,
            'priority' => $task->priority->value,
            'status' => $task->status->value,
            'was_reopened' => (bool) $task->was_reopened,
            'estimated_hours' => $task->estimated_hours !== null ? (string) $task->estimated_hours : null,
            'due_date' => $task->due_date?->toDateString(),
            'assignees' => $task->activeAssignments->map(fn ($assignment): array => [
                'id' => $assignment->employee->id,
                'employee_code' => $assignment->employee->employee_code,
                'name' => $assignment->employee->user->name,
            ])->values()->all(),
        ])->values()->all();

        $activeMemberEmployeeIds = $project->activeMembers->pluck('employee_id')->all();

        $availableEmployees = $viewer->can('manageMembers', $project)
            ? Employee::active()
                ->with('user:id,name')
                ->whereNotIn('id', $activeMemberEmployeeIds)
                ->orderBy('employee_code')
                ->get(['id', 'user_id', 'employee_code'])
                ->map(fn (Employee $employee): array => [
                    'id' => $employee->id,
                    'label' => "{$employee->user->name} ({$employee->employee_code})",
                ])->values()->all()
            : [];

        $taskCounts = Task::query()
            ->where('project_id', $project->id)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return Inertia::render('Projects/Show', [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'description' => $project->description,
                'client_name' => $project->client_name,
                'status' => $project->status->value,
                'starts_on' => $project->starts_on?->toDateString(),
                'due_on' => $project->due_on?->toDateString(),
                'archived_at' => $project->archived_at?->toIso8601String(),
                'created_by_name' => $project->creator?->name,
            ],
            'summary' => [
                'total' => (int) $taskCounts->sum(),
                'todo' => (int) ($taskCounts[TaskStatus::Todo->value] ?? 0),
                'in_progress' => (int) ($taskCounts[TaskStatus::InProgress->value] ?? 0),
                'blocked' => (int) ($taskCounts[TaskStatus::Blocked->value] ?? 0),
                'completed' => (int) ($taskCounts[TaskStatus::Completed->value] ?? 0),
                'cancelled' => (int) ($taskCounts[TaskStatus::Cancelled->value] ?? 0),
            ],
            'members' => $project->activeMembers->map(fn (ProjectMember $member): array => [
                'id' => $member->id,
                'employee_id' => $member->employee_id,
                'employee_code' => $member->employee->employee_code,
                'name' => $member->employee->user->name,
                'email' => $member->employee->user->email,
                'job_title' => $member->employee->job_title,
                'project_role' => $member->project_role->value,
                'joined_at' => $member->joined_at->toIso8601String(),
            ])->values()->all(),
            'tasks' => $tasks,
            'taskView' => $taskView,
            'availableEmployees' => $availableEmployees,
            'memberRoles' => array_map(
                fn (ProjectMemberRole $role): array => ['value' => $role->value, 'label' => $role->label()],
                ProjectMemberRole::cases(),
            ),
            'canUpdate' => $canManage,
            'canArchive' => $viewer->can('archive', $project),
            'canDelete' => $viewer->can('delete', $project),
            'deleteBlockReason' => $viewer->can('delete', $project)
                ? $deleteProjectAction->blockReason($project)
                : null,
            'canManageMembers' => $viewer->can('manageMembers', $project),
            'canCreateTask' => $viewer->can('createIn', [Task::class, $project]),
        ]);
    }

    public function edit(Project $project): Response
    {
        Gate::authorize('update', $project);

        return Inertia::render('Projects/Edit', [
            'project' => [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'description' => $project->description ?? '',
                'client_name' => $project->client_name ?? '',
                'status' => $project->status->value,
                'starts_on' => $project->starts_on?->toDateString() ?? '',
                'due_on' => $project->due_on?->toDateString() ?? '',
            ],
            'statuses' => array_map(
                fn (ProjectStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                ProjectStatus::cases(),
            ),
        ]);
    }

    public function update(
        UpdateProjectRequest $request,
        Project $project,
        UpdateProjectAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $action->handle($project, $request->validated(), $actor);

        return redirect()
            ->route('projects.show', $project)
            ->with('success', "Project {$project->code} updated successfully.");
    }

    public function destroy(
        Request $request,
        Project $project,
        DeleteProjectAction $action,
    ): RedirectResponse {
        Gate::authorize('delete', $project);

        /** @var User $actor */
        $actor = $request->user();
        $code = $project->code;

        try {
            $action->handle($project, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('projects.index')
            ->with('success', "Project {$code} deleted.");
    }
}
