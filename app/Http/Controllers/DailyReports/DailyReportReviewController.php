<?php

declare(strict_types=1);

namespace App\Http\Controllers\DailyReports;

use App\Actions\DailyReports\ReviewDailyReportAction;
use App\Enums\ApprovalStatus;
use App\Enums\DailyReportStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\DailyReports\ReviewDailyReportRequest;
use App\Models\DailyWorkReport;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DailyReportReviewController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewQueue', DailyWorkReport::class);

        /** @var User $user */
        $user = $request->user();
        $canReviewAny = $user->can(PermissionName::DailyReportsReviewAny->value);
        $viewerEmployeeId = $user->employee()->value('id');
        $status = (string) $request->string('status', DailyReportStatus::Submitted->value);

        $reports = DailyWorkReport::query()
            ->with(['employee:id,user_id,manager_id,employee_code', 'employee.user:id,name', 'reviewer:id,name'])
            ->withCount('reportTasks')
            ->when(! $canReviewAny, function ($query) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId !== null) {
                    $query->whereHas('employee', fn ($eq) => $eq->where('manager_id', $viewerEmployeeId));
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->when(in_array($status, DailyReportStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('work_date')
            ->latest('submitted_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (DailyWorkReport $report): array => [
                'id' => $report->id,
                'work_date' => $report->work_date->toDateString(),
                'status' => $report->status->value,
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'reviewed_by' => $report->reviewer?->name,
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'tasks_count' => $report->report_tasks_count,
                'employee_code' => $report->employee->employee_code,
                'employee_name' => $report->employee->user->name,
                'can_review' => $user->can('review', $report),
            ]);

        return Inertia::render('DailyReports/ReviewQueue', [
            'reports' => $reports,
            'filters' => [
                'status' => $status,
            ],
        ]);
    }

    public function decide(
        ReviewDailyReportRequest $request,
        DailyWorkReport $dailyReport,
        ReviewDailyReportAction $action,
    ): RedirectResponse {
        /** @var User $reviewer */
        $reviewer = $request->user();
        $decision = ApprovalStatus::from($request->string('decision')->toString());

        try {
            $action->handle($dailyReport, $reviewer, $decision, $request->validated('decision_note'));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Daily work report marked as {$decision->label()}.");
    }
}
