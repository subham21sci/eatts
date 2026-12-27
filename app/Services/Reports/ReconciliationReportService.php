<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\PermissionName;
use App\Enums\TaskTimerStatus;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\TaskTimeSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReconciliationReportService
{
    /**
     * Produces a neutral time reconciliation between net attendance and finalized task-tracked time.
     * Negative untracked values are preserved (never silently clamped to zero).
     *
     * @param  array{from?: string|null, to?: string|null, employee_id?: int|null}  $filters
     * @return list<array{
     *     employee_id: int,
     *     employee_code: string,
     *     employee_name: string,
     *     work_date: string,
     *     net_attendance_seconds: int,
     *     tracked_task_seconds: int,
     *     untracked_seconds: int,
     *     exceeds_attendance: bool,
     *     has_overlap: bool,
     *     attendance_sessions_count: int,
     *     task_sessions_count: int,
     * }>
     */
    public function build(User $viewer, array $filters): array
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $viewerEmployeeId = $viewer->employee()->value('id');

        $scopeEmployees = function (Builder $query) use ($canViewAny, $viewerEmployeeId, $filters): void {
            if (! $canViewAny) {
                if ($viewerEmployeeId === null) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereHas('employee', fn (Builder $eq) => $eq->where('id', $viewerEmployeeId)->orWhere('manager_id', $viewerEmployeeId));
                }
            }

            if (! empty($filters['employee_id'])) {
                $query->where('employee_id', (int) $filters['employee_id']);
            }

            if (! empty($filters['from'])) {
                $query->whereDate('work_date', '>=', (string) $filters['from']);
            }

            if (! empty($filters['to'])) {
                $query->whereDate('work_date', '<=', (string) $filters['to']);
            }
        };

        $attendanceSessions = AttendanceSession::query()
            ->tap($scopeEmployees)
            ->orderBy('clocked_in_at')
            ->get(['id', 'employee_id', 'work_date', 'clocked_in_at', 'clocked_out_at', 'net_work_seconds']);

        $taskSessions = TaskTimeSession::query()
            ->where('status', TaskTimerStatus::Stopped->value)
            ->tap($scopeEmployees)
            ->orderBy('started_at')
            ->get(['id', 'employee_id', 'work_date', 'started_at', 'ended_at', 'total_duration_seconds']);

        $keys = $attendanceSessions
            ->map(fn (AttendanceSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}")
            ->merge($taskSessions->map(fn (TaskTimeSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}"))
            ->unique()
            ->values();

        if ($keys->isEmpty()) {
            return [];
        }

        $employeeIds = $keys->map(fn (string $k): int => (int) explode('|', $k)[0])->unique()->all();
        $employees = Employee::query()
            ->with('user:id,name')
            ->whereIn('id', $employeeIds)
            ->get(['id', 'user_id', 'employee_code'])
            ->keyBy('id');

        $attendanceByKey = $attendanceSessions->groupBy(fn (AttendanceSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}");
        $taskByKey = $taskSessions->groupBy(fn (TaskTimeSession $s): string => "{$s->employee_id}|{$s->work_date->toDateString()}");

        return $keys->map(function (string $key) use ($employees, $attendanceByKey, $taskByKey): array {
            [$empIdStr, $workDate] = explode('|', $key);
            $empId = (int) $empIdStr;
            $employee = $employees->get($empId);

            /** @var Collection<int, AttendanceSession> $attGroup */
            $attGroup = $attendanceByKey->get($key, collect());
            /** @var Collection<int, TaskTimeSession> $taskGroup */
            $taskGroup = $taskByKey->get($key, collect());

            $netAttendance = (int) $attGroup->sum('net_work_seconds');
            $trackedTask = (int) $taskGroup->sum('total_duration_seconds');
            $untracked = $netAttendance - $trackedTask;

            $hasOverlap = $this->hasIntervalOverlap(
                $attGroup
                    ->filter(fn (AttendanceSession $s): bool => $s->clocked_out_at !== null)
                    ->map(fn (AttendanceSession $s): array => [$s->clocked_in_at->getTimestamp(), $s->clocked_out_at->getTimestamp()])
                    ->values()
                    ->all()
            ) || $this->hasIntervalOverlap(
                $taskGroup
                    ->filter(fn (TaskTimeSession $s): bool => $s->ended_at !== null)
                    ->map(fn (TaskTimeSession $s): array => [$s->started_at->getTimestamp(), $s->ended_at->getTimestamp()])
                    ->values()
                    ->all()
            );

            return [
                'employee_id' => $empId,
                'employee_code' => $employee?->employee_code ?? "EMP-#{$empId}",
                'employee_name' => $employee?->user->name ?? 'Unknown',
                'work_date' => $workDate,
                'net_attendance_seconds' => $netAttendance,
                'tracked_task_seconds' => $trackedTask,
                'untracked_seconds' => $untracked,
                'exceeds_attendance' => $untracked < 0,
                'has_overlap' => $hasOverlap,
                'attendance_sessions_count' => $attGroup->count(),
                'task_sessions_count' => $taskGroup->count(),
            ];
        })
            ->sortByDesc(fn (array $row): string => "{$row['work_date']}|{$row['employee_code']}")
            ->values()
            ->all();
    }

    /**
     * @param  list<array{0: int, 1: int}>  $intervals
     */
    private function hasIntervalOverlap(array $intervals): bool
    {
        if (count($intervals) < 2) {
            return false;
        }

        usort($intervals, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        for ($i = 1, $count = count($intervals); $i < $count; $i++) {
            if ($intervals[$i][0] < $intervals[$i - 1][1]) {
                return true;
            }
        }

        return false;
    }
}
