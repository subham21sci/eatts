<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\PermissionName;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AttendanceReportService
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    /**
     * @param  array{from?: string|null, to?: string|null, employee_id?: int|null, department_id?: int|null}  $filters
     * @return Builder<AttendanceSession>
     */
    public function baseQuery(User $viewer, array $filters): Builder
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $viewerEmployeeId = $viewer->employee()->value('id');

        return AttendanceSession::query()
            ->when(! $canViewAny, function (Builder $query) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->whereHas('employee', function (Builder $eq) use ($viewerEmployeeId): void {
                    $eq->where('id', $viewerEmployeeId)->orWhere('manager_id', $viewerEmployeeId);
                });
            })
            ->when(! empty($filters['employee_id']), fn (Builder $q) => $q->where('employee_id', (int) $filters['employee_id']))
            ->when(! empty($filters['department_id']), fn (Builder $q) => $q->whereHas(
                'employee',
                fn (Builder $eq) => $eq->where('department_id', (int) $filters['department_id']),
            ))
            ->when(! empty($filters['from']), fn (Builder $q) => $q->whereDate('work_date', '>=', (string) $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $q) => $q->whereDate('work_date', '<=', (string) $filters['to']));
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(AttendanceSession $session): array
    {
        $grossSeconds = $session->clocked_out_at !== null
            ? $this->calculator->elapsedSeconds($session->clocked_in_at, $session->clocked_out_at)
            : 0;

        $latestCorrection = $session->relationLoaded('correctionRequests')
            ? $session->correctionRequests->sortByDesc('id')->first()
            : null;

        return [
            'id' => $session->id,
            'employee_id' => $session->employee_id,
            'employee_code' => $session->employee->employee_code,
            'employee_name' => $session->employee->user->name,
            'department_name' => $session->employee->department?->name,
            'work_date' => $session->work_date->toDateString(),
            'work_mode' => $session->work_mode->value,
            'status' => $session->status->value,
            'clocked_in_at' => $session->clocked_in_at->toIso8601String(),
            'clocked_out_at' => $session->clocked_out_at?->toIso8601String(),
            'gross_seconds' => $grossSeconds,
            'total_break_seconds' => $session->total_break_seconds,
            'net_work_seconds' => $session->net_work_seconds,
            'correction_status' => $latestCorrection?->status->value ?? 'none',
        ];
    }

    /**
     * @param  Builder<AttendanceSession>  $baseQuery
     * @return array{
     *     daily: list<array{period: string, sessions: int, net_seconds: int, break_seconds: int}>,
     *     weekly: list<array{period: string, sessions: int, net_seconds: int, break_seconds: int}>,
     *     monthly: list<array{period: string, sessions: int, net_seconds: int, break_seconds: int}>,
     * }
     */
    public function summaries(Builder $baseQuery): array
    {
        /** @var Collection<int, AttendanceSession> $sessions */
        $sessions = (clone $baseQuery)
            ->select(['id', 'work_date', 'total_break_seconds', 'net_work_seconds'])
            ->orderByDesc('work_date')
            ->get();

        $daily = $this->groupSummary($sessions, fn (AttendanceSession $s): string => $s->work_date->toDateString());
        $weekly = $this->groupSummary($sessions, function (AttendanceSession $s): string {
            $date = CarbonImmutable::parse($s->work_date->toDateString());

            return $date->format('o-\WW');
        });
        $monthly = $this->groupSummary($sessions, fn (AttendanceSession $s): string => $s->work_date->format('Y-m'));

        return compact('daily', 'weekly', 'monthly');
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    public function allowedEmployeeOptions(User $viewer): array
    {
        $canViewAny = $viewer->can(PermissionName::ReportsViewAny->value);
        $viewerEmployeeId = $viewer->employee()->value('id');

        return Employee::query()
            ->with('user:id,name')
            ->when(! $canViewAny, function (Builder $query) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId === null) {
                    $query->whereRaw('1 = 0');

                    return;
                }

                $query->where(fn (Builder $q) => $q->where('id', $viewerEmployeeId)->orWhere('manager_id', $viewerEmployeeId));
            })
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'employee_code'])
            ->map(fn (Employee $emp): array => [
                'id' => $emp->id,
                'label' => "{$emp->user->name} ({$emp->employee_code})",
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, AttendanceSession>  $sessions
     * @param  callable(AttendanceSession): string  $keyResolver
     * @return list<array{period: string, sessions: int, net_seconds: int, break_seconds: int}>
     */
    private function groupSummary(Collection $sessions, callable $keyResolver): array
    {
        return $sessions
            ->groupBy($keyResolver)
            ->map(fn (Collection $group, string $period): array => [
                'period' => $period,
                'sessions' => $group->count(),
                'net_seconds' => (int) $group->sum('net_work_seconds'),
                'break_seconds' => (int) $group->sum('total_break_seconds'),
            ])
            ->sortKeysDesc()
            ->take(12)
            ->values()
            ->all();
    }
}
