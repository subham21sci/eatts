<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\DecideCorrectionRequestAction;
use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DecideCorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;

class CorrectionDecisionController extends Controller
{
    public function store(
        DecideCorrectionRequest $request,
        AttendanceCorrectionRequest $correction,
        DecideCorrectionRequestAction $action,
    ): RedirectResponse {
        /** @var User $decider */
        $decider = $request->user();
        $decision = ApprovalStatus::from($request->string('decision')->toString());

        try {
            $action->handle(
                correctionRequest: $correction,
                decider: $decider,
                decision: $decision,
                decisionNote: $request->validated('decision_note'),
            );
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Correction request {$decision->value}.");
    }
}
