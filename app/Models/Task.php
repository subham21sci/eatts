<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'project_id',
    'title',
    'description',
    'priority',
    'status',
    'estimated_hours',
    'due_date',
    'created_by',
    'completed_at',
    'cancelled_at',
])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'estimated_hours' => 'decimal:2',
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<TaskAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    /**
     * @return HasMany<TaskAssignment, $this>
     */
    public function activeAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    /**
     * @return HasMany<TaskStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class);
    }

    /**
     * @return HasMany<TaskTimeSession, $this>
     */
    public function timeSessions(): HasMany
    {
        return $this->hasMany(TaskTimeSession::class);
    }

    public function isAssignedToEmployee(int $employeeId): bool
    {
        if ($this->relationLoaded('activeAssignments')) {
            return $this->activeAssignments->contains('employee_id', $employeeId);
        }

        return $this->activeAssignments()->where('employee_id', $employeeId)->exists();
    }
}
