<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tasks;

use App\Actions\Tasks\AddTaskCommentAction;
use App\Enums\TaskCommentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tasks\StoreTaskCommentRequest;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class TaskCommentController extends Controller
{
    public function store(
        StoreTaskCommentRequest $request,
        Task $task,
        AddTaskCommentAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $type = TaskCommentType::from($request->string('comment_type')->toString());

        $action->handle($task, $actor, $type, $request->string('body')->toString());

        return redirect()
            ->route('tasks.show', $task)
            ->with('success', 'Comment posted.');
    }
}
