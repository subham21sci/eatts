<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\SubmitCorrectionRequestAction;
use App\Enums\CorrectionStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreCorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewQueue', AttendanceCorrectionRequest::class);

        /** @var User $user */
        $user = $request->user();
        $canReviewAny = $user->can(PermissionName::AttendanceCorrectionsReviewAny->value);
        $viewerEmployeeId = $user->employee()->value('id');
        $status = (string) $request->string('status', CorrectionStatus::Pending->value);

        $corrections = AttendanceCorrectionRequest::query()
            ->with([
                'employee:id,user_id,manager_id,employee_code',
                'employee.user:id,name,email',
                'attendanceSession:id,work_date,work_mode,clocked_in_at,clocked_out_at',
                'approval.decider:id,name',
            ])
            ->when(! $canReviewAny, function ($query) use ($viewerEmployeeId): void {
                if ($viewerEmployeeId !== null) {
                    $query->whereHas('employee', fn ($emp) => $emp->where('manager_id', $viewerEmployeeId));
                } else {
                    $query->whereRaw('1 = 0');
                }
            })
            ->when(in_array($status, CorrectionStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AttendanceCorrectionRequest $req): array => [
                'id' => $req->id,
                'attendance_session_id' => $req->attendance_session_id,
                'employee_code' => $req->employee->employee_code,
                'employee_name' => $req->employee->user->name,
                'work_date' => $req->attendanceSession->work_date->toDateString(),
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
                'can_review' => $user->can('review', $req),
            ]);

        return Inertia::render('Attendance/Corrections', [
            'corrections' => $corrections,
            'filters' => [
                'status' => $status,
            ],
        ]);
    }

    public function store(
        StoreCorrectionRequest $request,
        AttendanceSession $attendanceSession,
        SubmitCorrectionRequestAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($attendanceSession, $actor, $request->validated());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('attendance.show', $attendanceSession)
            ->with('success', 'Correction request submitted for review.');
    }
}
