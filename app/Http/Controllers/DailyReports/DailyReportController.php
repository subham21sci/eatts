<?php

declare(strict_types=1);

namespace App\Http\Controllers\DailyReports;

use App\Actions\DailyReports\SaveDailyReportAction;
use App\Actions\DailyReports\SubmitDailyReportAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\DailyReports\SaveDailyReportRequest;
use App\Models\DailyWorkReport;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DailyReportController extends Controller
{
    public function index(Request $request, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('viewOwn', DailyWorkReport::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        $reports = DailyWorkReport::query()
            ->withCount('reportTasks')
            ->with('reviewer:id,name')
            ->where('employee_id', $employee->id)
            ->orderByDesc('work_date')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (DailyWorkReport $report): array => [
                'id' => $report->id,
                'work_date' => $report->work_date->toDateString(),
                'status' => $report->status->value,
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'reviewed_by' => $report->reviewer?->name,
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'tasks_count' => $report->report_tasks_count,
                'is_editable' => $report->isEditable(),
            ]);

        return Inertia::render('DailyReports/Index', [
            'reports' => $reports,
            'todayWorkDate' => $calculator->workDateFor(now('UTC')),
        ]);
    }

    public function create(Request $request, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('create', DailyWorkReport::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        return Inertia::render('DailyReports/Form', [
            'report' => null,
            'defaultWorkDate' => (string) $request->string('work_date', $calculator->workDateFor(now('UTC'))),
            'availableTasks' => $this->availableTasksFor($employee),
        ]);
    }

    public function store(SaveDailyReportRequest $request, SaveDailyReportAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $report = $action->create($employee, $user, $request->validated());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage())->withInput();
        }

        return redirect()
            ->route('daily-reports.show', $report)
            ->with('success', 'Daily work report saved as draft.');
    }

    public function show(Request $request, DailyWorkReport $dailyReport): Response
    {
        Gate::authorize('view', $dailyReport);

        $dailyReport->load([
            'employee.user:id,name,email',
            'reviewer:id,name',
            'reportTasks.task:id,project_id,title,status',
            'reportTasks.task.project:id,code,name',
            'approvals' => fn ($q) => $q->with('decider:id,name')->orderByDesc('created_at')->orderByDesc('id'),
        ]);

        $trackedByTask = TaskTimeSession::query()
            ->where('employee_id', $dailyReport->employee_id)
            ->whereDate('work_date', $dailyReport->work_date->toDateString())
            ->with(['task:id,project_id,title', 'task.project:id,code,name'])
            ->get()
            ->groupBy('task_id')
            ->map(function ($sessions): array {
                $first = $sessions->first();

                return [
                    'task_id' => $first->task_id,
                    'task_title' => $first->task->title,
                    'project_code' => $first->task->project->code,
                    'total_seconds' => (int) $sessions->sum(fn (TaskTimeSession $s): int => $s->computedDurationSeconds()),
                ];
            })
            ->values()
            ->all();

        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('DailyReports/Show', [
            'report' => [
                'id' => $dailyReport->id,
                'work_date' => $dailyReport->work_date->toDateString(),
                'completed_work' => $dailyReport->completed_work,
                'work_in_progress' => $dailyReport->work_in_progress,
                'pending_work' => $dailyReport->pending_work,
                'blockers' => $dailyReport->blockers,
                'notes' => $dailyReport->notes,
                'status' => $dailyReport->status->value,
                'submitted_at' => $dailyReport->submitted_at?->toIso8601String(),
                'reviewed_by' => $dailyReport->reviewer?->name,
                'reviewed_at' => $dailyReport->reviewed_at?->toIso8601String(),
                'employee' => [
                    'id' => $dailyReport->employee->id,
                    'employee_code' => $dailyReport->employee->employee_code,
                    'name' => $dailyReport->employee->user->name,
                ],
                'tasks' => $dailyReport->reportTasks->map(fn ($rt): array => [
                    'id' => $rt->id,
                    'task_id' => $rt->task_id,
                    'title' => $rt->task->title,
                    'project_code' => $rt->task->project->code,
                    'summary' => $rt->summary,
                ])->values()->all(),
                'approvals' => $dailyReport->approvals->map(fn ($approval): array => [
                    'id' => $approval->id,
                    'status' => $approval->status->value,
                    'decision_note' => $approval->decision_note,
                    'decided_by' => $approval->decider?->name,
                    'decided_at' => $approval->decided_at?->toIso8601String(),
                    'created_at' => $approval->created_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'trackedSummary' => $trackedByTask,
            'canEdit' => $viewer->can('update', $dailyReport),
            'canSubmit' => $viewer->can('submit', $dailyReport),
            'canReview' => $viewer->can('review', $dailyReport),
        ]);
    }

    public function edit(DailyWorkReport $dailyReport): Response
    {
        Gate::authorize('update', $dailyReport);

        $dailyReport->load('reportTasks');

        return Inertia::render('DailyReports/Form', [
            'report' => [
                'id' => $dailyReport->id,
                'work_date' => $dailyReport->work_date->toDateString(),
                'completed_work' => $dailyReport->completed_work ?? '',
                'work_in_progress' => $dailyReport->work_in_progress ?? '',
                'pending_work' => $dailyReport->pending_work ?? '',
                'blockers' => $dailyReport->blockers ?? '',
                'notes' => $dailyReport->notes ?? '',
                'status' => $dailyReport->status->value,
                'tasks' => $dailyReport->reportTasks->map(fn ($rt): array => [
                    'task_id' => $rt->task_id,
                    'summary' => $rt->summary ?? '',
                ])->values()->all(),
            ],
            'defaultWorkDate' => $dailyReport->work_date->toDateString(),
            'availableTasks' => $this->availableTasksFor($dailyReport->employee),
        ]);
    }

    public function update(
        SaveDailyReportRequest $request,
        DailyWorkReport $dailyReport,
        SaveDailyReportAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->update($dailyReport, $actor, $request->validated());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('daily-reports.show', $dailyReport)
            ->with('success', 'Daily work report updated.');
    }

    public function submit(
        Request $request,
        DailyWorkReport $dailyReport,
        SubmitDailyReportAction $action,
    ): RedirectResponse {
        Gate::authorize('submit', $dailyReport);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($dailyReport, $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('daily-reports.show', $dailyReport)
            ->with('success', 'Daily work report submitted for review.');
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function availableTasksFor(Employee $employee): array
    {
        return Task::query()
            ->with('project:id,code')
            ->whereHas('assignments', fn ($q) => $q->where('employee_id', $employee->id))
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get(['id', 'project_id', 'title'])
            ->map(fn (Task $task): array => [
                'id' => $task->id,
                'label' => "[{$task->project->code}] {$task->title}",
            ])
            ->values()
            ->all();
    }
}
