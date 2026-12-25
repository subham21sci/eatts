<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Enums\BreakType;
use App\Enums\CorrectionType;
use App\Enums\WorkMode;
use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use App\Models\BreakSession;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(Request $request, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('viewOwn', AttendanceSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        $from = (string) $request->string('from');
        $to = (string) $request->string('to');

        $activeSession = AttendanceSession::query()
            ->with(['activeBreak', 'breaks' => fn ($q) => $q->orderBy('started_at')])
            ->where('employee_id', $employee->id)
            ->active()
            ->first();

        $history = AttendanceSession::query()
            ->withCount('breaks')
            ->withCount([
                'correctionRequests as pending_corrections_count' => fn ($q) => $q->pending(),
            ])
            ->where('employee_id', $employee->id)
            ->when($from !== '', fn ($q) => $q->whereDate('work_date', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('work_date', '<=', $to))
            ->orderByDesc('clocked_in_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (AttendanceSession $session): array => [
                'id' => $session->id,
                'work_date' => $session->work_date->toDateString(),
                'work_mode' => $session->work_mode->value,
                'status' => $session->status->value,
                'clocked_in_at' => $session->clocked_in_at->toIso8601String(),
                'clocked_out_at' => $session->clocked_out_at?->toIso8601String(),
                'total_break_seconds' => $session->total_break_seconds,
                'net_work_seconds' => $session->net_work_seconds,
                'breaks_count' => $session->breaks_count,
                'pending_corrections_count' => $session->pending_corrections_count,
            ]);

        $serverNow = now('UTC');

        return Inertia::render('Attendance/Index', [
            'serverUtcNow' => $serverNow->toIso8601String(),
            'todayWorkDate' => $calculator->workDateFor($serverNow),
            'defaultWorkMode' => $employee->default_work_mode->value,
            'activeSession' => $activeSession !== null ? [
                'id' => $activeSession->id,
                'work_date' => $activeSession->work_date->toDateString(),
                'work_mode' => $activeSession->work_mode->value,
                'status' => $activeSession->status->value,
                'clocked_in_at' => $activeSession->clocked_in_at->toIso8601String(),
                'total_break_seconds' => $activeSession->total_break_seconds,
                'active_break' => $activeSession->activeBreak !== null ? [
                    'id' => $activeSession->activeBreak->id,
                    'break_type' => $activeSession->activeBreak->break_type->value,
                    'started_at' => $activeSession->activeBreak->started_at->toIso8601String(),
                ] : null,
                'breaks' => $activeSession->breaks->map(fn (BreakSession $break): array => [
                    'id' => $break->id,
                    'break_type' => $break->break_type->value,
                    'started_at' => $break->started_at->toIso8601String(),
                    'ended_at' => $break->ended_at?->toIso8601String(),
                    'duration_seconds' => $break->duration_seconds,
                ])->values()->all(),
            ] : null,
            'history' => $history,
            'filters' => [
                'from' => $from,
                'to' => $to,
            ],
            'workModes' => array_map(
                fn (WorkMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                WorkMode::cases(),
            ),
            'breakTypes' => array_map(
                fn (BreakType $type): array => ['value' => $type->value, 'label' => $type->label()],
                BreakType::cases(),
            ),
        ]);
    }

    public function show(Request $request, AttendanceSession $attendanceSession): Response
    {
        Gate::authorize('view', $attendanceSession);

        $attendanceSession->load([
            'employee.user:id,name,email',
            'employee.department:id,name,code',
            'breaks' => fn ($q) => $q->orderBy('started_at'),
            'events' => fn ($q) => $q->with('actor:id,name')->orderBy('occurred_at')->orderBy('id'),
            'correctionRequests' => fn ($q) => $q->with('approval.decider:id,name')->latest('created_at'),
        ]);

        /** @var User $viewer */
        $viewer = $request->user();

        return Inertia::render('Attendance/Show', [
            'session' => [
                'id' => $attendanceSession->id,
                'work_date' => $attendanceSession->work_date->toDateString(),
                'work_mode' => $attendanceSession->work_mode->value,
                'status' => $attendanceSession->status->value,
                'clocked_in_at' => $attendanceSession->clocked_in_at->toIso8601String(),
                'clocked_out_at' => $attendanceSession->clocked_out_at?->toIso8601String(),
                'total_break_seconds' => $attendanceSession->total_break_seconds,
                'net_work_seconds' => $attendanceSession->net_work_seconds,
                'employee' => [
                    'id' => $attendanceSession->employee->id,
                    'employee_code' => $attendanceSession->employee->employee_code,
                    'name' => $attendanceSession->employee->user->name,
                    'email' => $attendanceSession->employee->user->email,
                    'department' => $attendanceSession->employee->department?->name,
                ],
                'breaks' => $attendanceSession->breaks->map(fn (BreakSession $break): array => [
                    'id' => $break->id,
                    'break_type' => $break->break_type->value,
                    'started_at' => $break->started_at->toIso8601String(),
                    'ended_at' => $break->ended_at?->toIso8601String(),
                    'duration_seconds' => $break->duration_seconds,
                ])->values()->all(),
                'events' => $attendanceSession->events->map(fn ($event): array => [
                    'id' => $event->id,
                    'event_type' => $event->event_type->value,
                    'source' => $event->source->value,
                    'occurred_at' => $event->occurred_at->toIso8601String(),
                    'actor_name' => $event->actor?->name,
                    'correction_request_id' => $event->correction_request_id,
                    'metadata' => $event->metadata,
                ])->values()->all(),
                'correction_requests' => $attendanceSession->correctionRequests->map(fn (AttendanceCorrectionRequest $req): array => [
                    'id' => $req->id,
                    'correction_type' => $req->correction_type->value,
                    'original_clock_in_at' => $req->original_clock_in_at->toIso8601String(),
                    'original_clock_out_at' => $req->original_clock_out_at?->toIso8601String(),
                    'original_work_mode' => $req->original_work_mode->value,
                    'requested_clock_in_at' => $req->requested_clock_in_at?->toIso8601String(),
                    'requested_clock_out_at' => $req->requested_clock_out_at?->toIso8601String(),
                    'requested_work_mode' => $req->requested_work_mode?->value,
                    'reason' => $req->reason,
                    'status' => $req->status->value,
                    'created_at' => $req->created_at?->toIso8601String(),
                    'decided_by' => $req->approval?->decider?->name,
                    'decision_note' => $req->approval?->decision_note,
                    'decided_at' => $req->approval?->decided_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'canRequestCorrection' => $viewer->can('requestFor', [AttendanceCorrectionRequest::class, $attendanceSession])
                && ! $attendanceSession->correctionRequests->contains(fn (AttendanceCorrectionRequest $req): bool => $req->status->value === 'pending'),
            'correctionTypes' => array_map(
                fn (CorrectionType $type): array => ['value' => $type->value, 'label' => $type->label()],
                CorrectionType::cases(),
            ),
            'workModes' => array_map(
                fn (WorkMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                WorkMode::cases(),
            ),
        ]);
    }
}
