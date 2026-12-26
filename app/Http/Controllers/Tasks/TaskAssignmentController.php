<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\SyncTaskAssignmentsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\AssignTaskRequest;
use App\Models\Task;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;

class TaskAssignmentController extends Controller
{
    public function store(
        AssignTaskRequest $request,
        Task $task,
        SyncTaskAssignmentsAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->handle($task, $request->validated('assignee_ids'), $actor);
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Task assignments updated.');
    }
}
