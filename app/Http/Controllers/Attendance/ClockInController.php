<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\ClockInAction;
use App\Enums\WorkMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ClockInRequest;
use App\Models\Employee;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;

class ClockInController extends Controller
{
    public function store(ClockInRequest $request, ClockInAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle(
                employee: $employee,
                actor: $user,
                workMode: WorkMode::from($request->string('work_mode')->toString()),
            );
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('attendance.index')
            ->with('success', 'Clocked in successfully.');
    }
}
