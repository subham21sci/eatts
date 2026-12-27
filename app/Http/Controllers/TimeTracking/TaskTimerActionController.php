<?php

declare(strict_types=1);

namespace App\Http\Controllers\TimeTracking;

use App\Actions\TimeTracking\PauseTaskTimerAction;
use App\Actions\TimeTracking\ResumeTaskTimerAction;
use App\Actions\TimeTracking\StartTaskTimerAction;
use App\Actions\TimeTracking\StopTaskTimerAction;
use App\Actions\TimeTracking\SwitchTaskTimerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\TimeTracking\StartTaskTimerRequest;
use App\Http\Requests\TimeTracking\SwitchTaskTimerRequest;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskTimeSession;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TaskTimerActionController extends Controller
{
    public function start(StartTaskTimerRequest $request, StartTaskTimerAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();
        $task = Task::findOrFail($request->integer('task_id'));

        try {
            $action->handle($employee, $task, $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('time-tracking.index')
            ->with('success', "Timer started on \"{$task->title}\".");
    }

    public function pause(Request $request, PauseTaskTimerAction $action): RedirectResponse
    {
        Gate::authorize('trackOwn', TaskTimeSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle($employee, $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('time-tracking.index')
            ->with('success', 'Task timer paused.');
    }

    public function resume(Request $request, ResumeTaskTimerAction $action): RedirectResponse
    {
        Gate::authorize('trackOwn', TaskTimeSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle($employee, $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('time-tracking.index')
            ->with('success', 'Task timer resumed.');
    }

    public function stop(Request $request, StopTaskTimerAction $action): RedirectResponse
    {
        Gate::authorize('trackOwn', TaskTimeSession::class);

        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();

        try {
            $action->handle($employee, $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('time-tracking.index')
            ->with('success', 'Task timer stopped and finalized.');
    }

    public function switchTask(SwitchTaskTimerRequest $request, SwitchTaskTimerAction $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Employee $employee */
        $employee = $user->employee()->firstOrFail();
        $targetTask = Task::findOrFail($request->integer('task_id'));

        try {
            $action->handle($employee, $targetTask, $user);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('time-tracking.index')
            ->with('success', "Switched timer to \"{$targetTask->title}\".");
    }
}
