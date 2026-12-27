<?php

declare(strict_types=1);

namespace App\Actions\Tasks;

use App\Enums\TaskCommentType;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailyReports\DailyWorkReportEventDispatcher;
use Illuminate\Support\Facades\DB;

class AddTaskCommentAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function handle(
        Task $task,
        User $actor,
        TaskCommentType $commentType,
        string $body,
    ): TaskComment {
        return DB::transaction(function () use ($task, $actor, $commentType, $body): TaskComment {
            $comment = TaskComment::create([
                'task_id' => $task->id,
                'author_user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => trim($body),
            ]);

            $this->auditLogger->log(
                event: $commentType === TaskCommentType::Blocker ? 'task.blocker_reported' : 'task.comment_added',
                auditable: $task,
                newValues: [
                    'comment_id' => $comment->id,
                    'comment_type' => $commentType->value,
                ],
                actor: $actor,
            );

            $actorEmployeeId = $actor->employee()->value('id');
            if ($actorEmployeeId !== null) {
                app(DailyWorkReportEventDispatcher::class)->refreshForEmployee((int) $actorEmployeeId, $comment->created_at);
            }

            return $comment->load('author:id,name');
        });
    }
}
