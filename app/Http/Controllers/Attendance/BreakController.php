<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\EndBreakAction;
use App\Actions\Attendance\StartBreakAction;
use App\Enums\BreakType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StartBreakRequest;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BreakController extends Controller
{
    public function store(StartBreakRequest $request, StartBreakAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle(
                employee: $employee,
                actor: $user,
                breakType: BreakType::from($request->string('break_type')->toString()),
            );
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('attendance.index')
            ->with('success', 'Break started.');
    }

    public function end(Request $request, EndBreakAction $action): RedirectResponse
    {
        Gate::authorize('trackOwn', AttendanceSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle(employee: $employee, actor: $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('attendance.index')
            ->with('success', 'Break ended.');
    }
}
