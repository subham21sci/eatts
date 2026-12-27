<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\TimeTracking\StartTaskTimerAction;
use App\Enums\AttendanceStatus;
use App\Enums\CorrectionStatus;
use App\Enums\DailyReportStatus;
use App\Enums\PermissionName;
use App\Enums\ProjectStatus;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\DailyWorkReport;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AttendanceCalculator $calculator): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing(['employee.department:id,name,code', 'employee.manager.user:id,name', 'roles:id,name,display_name,is_active']);

        $nowUtc = now('UTC');
        $todayWorkDate = $calculator->workDateFor($nowUtc);
        $metrics = [];

        if ($user->can(PermissionName::EmployeesViewAny->value)) {
            $metrics[] = [
                'label' => 'Active Employees',
                'value' => Employee::active()->count(),
                'hint' => 'Inactive accounts excluded',
            ];
            $metrics[] = [
                'label' => 'Departments',
                'value' => Department::active()->count(),
                'hint' => 'Active organizational units',
            ];
        }

        if ($user->can(PermissionName::EmployeesViewTeam->value) && ! $user->can(PermissionName::EmployeesViewAny->value)) {
            $teamCount = $user->employee !== null
                ? Employee::active()->where('manager_id', $user->employee->id)->count()
                : 0;

            $metrics[] = [
                'label' => 'Direct Reports',
                'value' => $teamCount,
                'hint' => 'Active team members',
            ];
        }

        if ($user->can(PermissionName::AuditLogsView->value)) {
            $metrics[] = [
                'label' => 'Audit Events',
                'value' => AuditLog::count(),
                'hint' => 'Append-only records',
            ];
        }

        $myDay = $user->employee !== null && $user->employee->is_active
            ? $this->buildMyDay($user, $user->employee, $todayWorkDate, $nowUtc, $calculator)
            : null;

        $teamActions = $this->buildTeamActions($user);

        return Inertia::render('Dashboard/Index', [
            'metrics' => $metrics,
            'profile' => $user->employee !== null ? [
                'id' => $user->employee->id,
                'employee_code' => $user->employee->employee_code,
                'job_title' => $user->employee->job_title,
                'default_work_mode' => $user->employee->default_work_mode->value,
                'department_name' => $user->employee->department?->name,
                'manager_name' => $user->employee->manager?->user?->name,
                'joined_on' => $user->employee->joined_on?->toDateString(),
            ] : null,
            'myDay' => $myDay,
            'teamActions' => $teamActions,
            'todayWorkDate' => $todayWorkDate,
            'serverUtcNow' => $nowUtc->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMyDay(
        User $user,
        Employee $employee,
        string $todayWorkDate,
        CarbonInterface $nowUtc,
        AttendanceCalculator $calculator,
    ): array {
        $canTrackAttendance = $user->can(PermissionName::AttendanceTrackOwn->value);
        $canTrackTime = $user->can(PermissionName::TimeTrackingTrackOwn->value);
        $canManageDailyReport = $user->can(PermissionName::DailyReportsManageOwn->value);

        $attendancePayload = null;
        if ($canTrackAttendance || $user->can(PermissionName::AttendanceViewOwn->value)) {
            $activeSession = AttendanceSession::query()
                ->with('activeBreak')
                ->where('employee_id', $employee->id)
                ->active()
                ->first();

            $latestSession = $activeSession ?? AttendanceSession::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $todayWorkDate)
                ->latest('clocked_in_at')
                ->first();

            if ($latestSession instanceof AttendanceSession) {
                $grossSeconds = $latestSession->clocked_out_at !== null
                    ? $calculator->elapsedSeconds($latestSession->clocked_in_at, $latestSession->clocked_out_at)
                    : $calculator->elapsedSeconds($latestSession->clocked_in_at, $nowUtc);

                $activeBreakSeconds = $latestSession->activeBreak !== null
                    ? $calculator->elapsedSeconds($latestSession->activeBreak->started_at, $nowUtc)
                    : 0;

                $totalBreakSeconds = $latestSession->total_break_seconds + $activeBreakSeconds;

                $attendancePayload = [
                    'id' => $latestSession->id,
                    'status' => $latestSession->status->value,
                    'work_mode' => $latestSession->work_mode->value,
                    'work_date' => $latestSession->work_date->toDateString(),
                    'clocked_in_at' => $latestSession->clocked_in_at->toIso8601String(),
                    'clocked_out_at' => $latestSession->clocked_out_at?->toIso8601String(),
                    'total_break_seconds' => $totalBreakSeconds,
                    'elapsed_work_seconds' => max(0, $grossSeconds - $totalBreakSeconds),
                    'active_break' => $latestSession->activeBreak !== null ? [
                        'id' => $latestSession->activeBreak->id,
                        'break_type' => $latestSession->activeBreak->break_type->value,
                        'started_at' => $latestSession->activeBreak->started_at->toIso8601String(),
                    ] : null,
                ];
            }
        }

        $activeTimerPayload = null;
        $trackableTasks = [];

        if ($canTrackTime || $user->can(PermissionName::TimeTrackingViewOwn->value)) {
            $activeTimer = TaskTimeSession::query()
                ->with(['task:id,project_id,title,status', 'task.project:id,code,name'])
                ->where('employee_id', $employee->id)
                ->active()
                ->first();

            if ($activeTimer instanceof TaskTimeSession) {
                $activeTimerPayload = [
                    'id' => $activeTimer->id,
                    'status' => $activeTimer->status->value,
                    'started_at' => $activeTimer->started_at->toIso8601String(),
                    'duration_seconds' => $activeTimer->computedDurationSeconds($nowUtc),
                    'task' => [
                        'id' => $activeTimer->task->id,
                        'title' => $activeTimer->task->title,
                    ],
                    'project' => [
                        'code' => $activeTimer->task->project->code,
                        'name' => $activeTimer->task->project->name,
                    ],
                ];
            } elseif ($canTrackTime) {
                $trackableTasks = Task::query()
                    ->with('project:id,code,name')
                    ->whereIn('status', StartTaskTimerAction::TRACKABLE_STATUSES)
                    ->whereHas('project', fn ($q) => $q->where('status', '!=', ProjectStatus::Archived->value))
                    ->whereHas('assignments', fn ($q) => $q->where('employee_id', $employee->id)->whereNotNull('active_flag'))
                    ->orderBy('title')
                    ->limit(30)
                    ->get(['id', 'project_id', 'title'])
                    ->map(static fn (Task $task): array => [
                        'id' => $task->id,
                        'label' => "[{$task->project->code}] {$task->title}",
                    ])
                    ->values()
                    ->all();
            }
        }

        $todayReportPayload = null;
        if ($canManageDailyReport) {
            $todayReport = DailyWorkReport::query()
                ->where('employee_id', $employee->id)
                ->whereDate('work_date', $todayWorkDate)
                ->first();

            if ($todayReport instanceof DailyWorkReport) {
                $todayReportPayload = [
                    'id' => $todayReport->id,
                    'status' => $todayReport->status->value,
                    'source_mode' => $todayReport->source_mode,
                    'generation_version' => $todayReport->generation_version,
                    'daily_tracked_seconds' => (int) ($todayReport->generated_snapshot['totals']['daily_tracked_seconds'] ?? 0),
                    'has_incomplete_timer' => $todayReport->has_incomplete_timer,
                    'has_pending_correction' => $todayReport->has_pending_correction,
                    'submitted_at' => $todayReport->submitted_at?->toIso8601String(),
                    'is_editable' => $todayReport->isEditable(),
                ];
            }
        }

        return [
            'canTrackAttendance' => $canTrackAttendance,
            'canTrackTime' => $canTrackTime,
            'canManageDailyReport' => $canManageDailyReport,
            'defaultWorkMode' => $employee->default_work_mode->value,
            'attendance' => $attendancePayload,
            'activeTimer' => $activeTimerPayload,
            'trackableTasks' => $trackableTasks,
            'todayReport' => $todayReportPayload,
        ];
    }

    /**
     * @return list<array{label: string, value: int, hint: string, href: string, tone: string}>
     */
    private function buildTeamActions(User $user): array
    {
        $items = [];
        $viewerEmployeeId = $user->employee?->id;

        if ($user->can(PermissionName::DailyReportsReviewAny->value) || $user->can(PermissionName::DailyReportsReviewTeam->value)) {
            $reviewAny = $user->can(PermissionName::DailyReportsReviewAny->value);
            $pendingReports = DailyWorkReport::query()
                ->whereIn('status', [
                    DailyReportStatus::Submitted->value,
                    DailyReportStatus::UnderManagerReview->value,
                ])
                ->when($viewerEmployeeId !== null, fn ($q) => $q->where('employee_id', '!=', $viewerEmployeeId))
                ->when(! $reviewAny, function ($query) use ($viewerEmployeeId): void {
                    if ($viewerEmployeeId !== null) {
                        $query->whereHas('employee', fn ($eq) => $eq->where('manager_id', $viewerEmployeeId));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                })
                ->count();

            $items[] = [
                'label' => 'Report Reviews',
                'value' => $pendingReports,
                'hint' => 'Submitted daily reports waiting',
                'href' => '/daily-reports/reviews?status=reviewable',
                'tone' => $pendingReports > 0 ? 'warning' : 'neutral',
            ];
        }

        if ($user->can(PermissionName::AttendanceCorrectionsReviewAny->value) || $user->can(PermissionName::AttendanceCorrectionsReviewTeam->value)) {
            $reviewAny = $user->can(PermissionName::AttendanceCorrectionsReviewAny->value);
            $pendingCorrections = AttendanceCorrectionRequest::query()
                ->where('status', CorrectionStatus::Pending->value)
                ->when($viewerEmployeeId !== null, fn ($q) => $q->where('employee_id', '!=', $viewerEmployeeId))
                ->when(! $reviewAny, function ($query) use ($viewerEmployeeId): void {
                    if ($viewerEmployeeId !== null) {
                        $query->whereHas('employee', fn ($eq) => $eq->where('manager_id', $viewerEmployeeId));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                })
                ->count();

            $items[] = [
                'label' => 'Pending Corrections',
                'value' => $pendingCorrections,
                'hint' => 'Attendance requests to review',
                'href' => '/attendance/corrections',
                'tone' => $pendingCorrections > 0 ? 'warning' : 'neutral',
            ];
        }

        if ($user->can(PermissionName::AttendanceViewAny->value) || $user->can(PermissionName::AttendanceViewTeam->value)) {
            $viewAny = $user->can(PermissionName::AttendanceViewAny->value);
            $activeTeamSessions = AttendanceSession::query()
                ->active()
                ->when(! $viewAny, function ($query) use ($viewerEmployeeId): void {
                    if ($viewerEmployeeId !== null) {
                        $query->whereHas('employee', fn ($eq) => $eq->where('manager_id', $viewerEmployeeId));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                })
                ->get(['status']);

            $clockedInCount = $activeTeamSessions->count();
            $onBreakCount = $activeTeamSessions->where('status', AttendanceStatus::OnBreak)->count();

            $items[] = [
                'label' => 'Team Clocked In',
                'value' => $clockedInCount,
                'hint' => $onBreakCount > 0 ? "{$onBreakCount} currently on break" : 'Active attendance sessions',
                'href' => '/attendance/team',
                'tone' => $clockedInCount > 0 ? 'info' : 'neutral',
            ];
        }

        return $items;
    }
}
