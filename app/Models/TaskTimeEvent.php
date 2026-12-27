<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskTimeEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'task_time_session_id',
    'employee_id',
    'task_id',
    'event_type',
    'occurred_at',
    'actor_user_id',
    'metadata',
    'created_at',
])]
class TaskTimeEvent extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Task time events are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Task time events are append-only and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => TaskTimeEventType::class,
            'occurred_at' => 'datetime',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<TaskTimeSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(TaskTimeSession::class, 'task_time_session_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
