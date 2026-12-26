<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\TransitionTaskStatusAction;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\TransitionTaskStatusRequest;
use App\Models\Task;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;

class TaskStatusController extends Controller
{
    public function store(
        TransitionTaskStatusRequest $request,
        Task $task,
        TransitionTaskStatusAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $toStatus = TaskStatus::from($request->string('status')->toString());

        try {
            $action->handle($task, $toStatus, $actor, $request->validated('note'));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', "Task status updated to {$toStatus->label()}.");
    }
}
