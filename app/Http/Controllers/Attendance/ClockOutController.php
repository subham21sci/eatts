<?php

declare(strict_types=1);

namespace App\Http\Controllers\Attendance;

use App\Actions\Attendance\ClockOutAction;
use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClockOutController extends Controller
{
    public function store(Request $request, ClockOutAction $action): RedirectResponse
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
            ->with('success', 'Clocked out successfully.');
    }
}
