<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFilterRequest;
use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\Reports\AttendanceReportService;
use App\Services\Reports\CsvExporter;
use App\Services\Reports\ReconciliationReportService;
use App\Services\Reports\TimeAndProjectReportService;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function attendance(
        ReportFilterRequest $request,
        AttendanceReportService $service,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validated();

        $baseQuery = $service->baseQuery($user, $filters);

        $rows = (clone $baseQuery)
            ->with([
                'employee:id,user_id,department_id,employee_code',
                'employee.user:id,name',
                'employee.department:id,name',
                'correctionRequests:id,attendance_session_id,status',
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('clocked_in_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn ($session): array => $service->formatRow($session));

        return Inertia::render('Reports/Attendance', [
            'rows' => $rows,
            'summaries' => $service->summaries($baseQuery),
            'employees' => $service->allowedEmployeeOptions($user),
            'departments' => Department::active()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Department $d): array => ['id' => $d->id, 'label' => $d->name])
                ->values()
                ->all(),
            'filters' => [
                'from' => (string) ($filters['from'] ?? ''),
                'to' => (string) ($filters['to'] ?? ''),
                'employee_id' => isset($filters['employee_id']) ? (string) $filters['employee_id'] : '',
                'department_id' => isset($filters['department_id']) ? (string) $filters['department_id'] : '',
            ],
            'canExport' => $user->can(PermissionName::ReportsExport->value),
        ]);
    }

    public function attendanceExport(
        ReportFilterRequest $request,
        AttendanceReportService $service,
        CsvExporter $exporter,
    ): StreamedResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can(PermissionName::ReportsExport->value), 403);

        $sessions = $service->baseQuery($user, $request->validated())
            ->with([
                'employee:id,user_id,department_id,employee_code',
                'employee.user:id,name',
                'employee.department:id,name',
                'correctionRequests:id,attendance_session_id,status',
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('clocked_in_at')
            ->cursor();

        $rows = (function () use ($sessions, $service) {
            foreach ($sessions as $session) {
                $row = $service->formatRow($session);
                yield [
                    $row['employee_code'],
                    $row['employee_name'],
                    $row['department_name'] ?? '',
                    $row['work_date'],
                    $row['work_mode'],
                    $row['status'],
                    $row['clocked_in_at'],
                    $row['clocked_out_at'] ?? '',
                    $row['gross_seconds'],
                    $row['total_break_seconds'],
                    $row['net_work_seconds'],
                    $row['correction_status'],
                ];
            }
        })();

        return $exporter->stream('attendance-report.csv', [
            'Employee Code',
            'Employee Name',
            'Department',
            'Work Date (IST)',
            'Work Mode',
            'Status',
            'Clock In (UTC)',
            'Clock Out (UTC)',
            'Total Attendance Seconds',
            'Total Break Seconds',
            'Net Attendance Seconds',
            'Correction Status',
        ], $rows);
    }

    public function timeTracking(
        ReportFilterRequest $request,
        TimeAndProjectReportService $service,
        AttendanceReportService $attendanceService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validated();

        return Inertia::render('Reports/TimeTracking', [
            ...$service->buildTimeReport($user, $filters),
            'employees' => $attendanceService->allowedEmployeeOptions($user),
            'projects' => $this->projectOptions($user),
            'filters' => [
                'from' => (string) ($filters['from'] ?? ''),
                'to' => (string) ($filters['to'] ?? ''),
                'employee_id' => isset($filters['employee_id']) ? (string) $filters['employee_id'] : '',
                'project_id' => isset($filters['project_id']) ? (string) $filters['project_id'] : '',
            ],
            'canExport' => $user->can(PermissionName::ReportsExport->value),
        ]);
    }

    public function timeTrackingExport(
        ReportFilterRequest $request,
        TimeAndProjectReportService $service,
        CsvExporter $exporter,
    ): StreamedResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can(PermissionName::ReportsExport->value), 403);

        $data = $service->buildTimeReport($user, $request->validated());

        $rows = array_map(fn (array $row): array => [
            $row['employee_code'],
            $row['employee_name'],
            $row['work_date'],
            $row['project_code'],
            $row['project_name'],
            $row['task_title'],
            $row['sessions_count'],
            $row['total_seconds'],
            round($row['total_seconds'] / 3600, 2),
        ], $data['employeeRows']);

        return $exporter->stream('task-time-report.csv', [
            'Employee Code',
            'Employee Name',
            'Work Date (IST)',
            'Project Code',
            'Project Name',
            'Task Title',
            'Sessions Count',
            'Total Seconds',
            'Total Hours',
        ], $rows);
    }

    public function projects(
        ReportFilterRequest $request,
        TimeAndProjectReportService $service,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validated();

        return Inertia::render('Reports/Projects', [
            'rows' => $service->buildProjectReport($user, $filters),
            'projects' => $this->projectOptions($user),
            'filters' => [
                'from' => (string) ($filters['from'] ?? ''),
                'to' => (string) ($filters['to'] ?? ''),
                'project_id' => isset($filters['project_id']) ? (string) $filters['project_id'] : '',
            ],
            'canExport' => $user->can(PermissionName::ReportsExport->value),
        ]);
    }

    public function projectsExport(
        ReportFilterRequest $request,
        TimeAndProjectReportService $service,
        CsvExporter $exporter,
    ): StreamedResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can(PermissionName::ReportsExport->value), 403);

        $rows = array_map(fn (array $row): array => [
            $row['code'],
            $row['name'],
            $row['status'],
            $row['total_tasks'],
            $row['completed_tasks'],
            $row['pending_tasks'],
            $row['estimated_hours'],
            $row['actual_hours'],
        ], $service->buildProjectReport($user, $request->validated()));

        return $exporter->stream('project-report.csv', [
            'Project Code',
            'Project Name',
            'Status',
            'Total Tasks',
            'Completed Tasks',
            'Pending Tasks',
            'Estimated Hours',
            'Actual Tracked Hours',
        ], $rows);
    }

    public function reconciliation(
        ReportFilterRequest $request,
        ReconciliationReportService $service,
        AttendanceReportService $attendanceService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validated();

        return Inertia::render('Reports/Reconciliation', [
            'rows' => $service->build($user, $filters),
            'employees' => $attendanceService->allowedEmployeeOptions($user),
            'filters' => [
                'from' => (string) ($filters['from'] ?? ''),
                'to' => (string) ($filters['to'] ?? ''),
                'employee_id' => isset($filters['employee_id']) ? (string) $filters['employee_id'] : '',
            ],
            'canExport' => $user->can(PermissionName::ReportsExport->value),
        ]);
    }

    public function reconciliationExport(
        ReportFilterRequest $request,
        ReconciliationReportService $service,
        CsvExporter $exporter,
    ): StreamedResponse {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can(PermissionName::ReportsExport->value), 403);

        $rows = array_map(fn (array $row): array => [
            $row['employee_code'],
            $row['employee_name'],
            $row['work_date'],
            $row['net_attendance_seconds'],
            $row['tracked_task_seconds'],
            $row['untracked_seconds'],
            $row['exceeds_attendance'] ? 'YES' : 'NO',
            $row['has_overlap'] ? 'YES' : 'NO',
        ], $service->build($user, $request->validated()));

        return $exporter->stream('time-reconciliation-report.csv', [
            'Employee Code',
            'Employee Name',
            'Work Date (IST)',
            'Net Attendance Seconds',
            'Tracked Task Seconds',
            'Untracked Seconds (Signed)',
            'Tracked Exceeds Attendance',
            'Overlap Detected',
        ], $rows);
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function projectOptions(User $viewer): array
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $employeeId = $viewer->employee()->value('id');

        return Project::query()
            ->when(! $canViewAny, function ($q) use ($viewer, $employeeId): void {
                $q->where(function ($sub) use ($viewer, $employeeId): void {
                    $sub->where('created_by', $viewer->id);

                    if ($employeeId !== null) {
                        $sub->orWhereHas('activeMembers', fn ($mq) => $mq->where('employee_id', $employeeId));
                    }
                });
            })
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(fn (Project $p): array => ['id' => $p->id, 'label' => "{$p->code} — {$p->name}"])
            ->values()
            ->all();
    }
}
