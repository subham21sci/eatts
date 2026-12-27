<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskTimerStatus;
use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonInterface;
use Database\Factories\TaskTimeSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'employee_id',
    'task_id',
    'work_date',
    'status',
    'started_at',
    'ended_at',
    'accumulated_seconds',
    'current_segment_started_at',
    'total_duration_seconds',
    'active_flag',
])]
class TaskTimeSession extends Model
{
    /** @use HasFactory<TaskTimeSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'status' => TaskTimerStatus::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'accumulated_seconds' => 'integer',
            'current_segment_started_at' => 'datetime',
            'total_duration_seconds' => 'integer',
            'active_flag' => 'integer',
        ];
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
     * @return HasMany<TaskTimeEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(TaskTimeEvent::class);
    }

    public function computedDurationSeconds(?CarbonInterface $asOfUtc = null): int
    {
        if ($this->status === TaskTimerStatus::Stopped) {
            return $this->total_duration_seconds;
        }

        if ($this->status === TaskTimerStatus::Paused || $this->current_segment_started_at === null) {
            return $this->accumulated_seconds;
        }

        $calculator = app(AttendanceCalculator::class);
        $segmentSeconds = $calculator->elapsedSeconds($this->current_segment_started_at, $asOfUtc ?? now('UTC'));

        return $this->accumulated_seconds + $segmentSeconds;
    }

    /**
     * @param  Builder<TaskTimeSession>  $query
     * @return Builder<TaskTimeSession>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereNotNull('active_flag');
    }
}
