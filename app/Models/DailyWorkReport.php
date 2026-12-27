<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DailyReportStatus;
use Database\Factories\DailyWorkReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'employee_id',
    'work_date',
    'completed_work',
    'work_in_progress',
    'pending_work',
    'blockers',
    'notes',
    'status',
    'submitted_at',
    'reviewed_by',
    'reviewed_at',
])]
class DailyWorkReport extends Model
{
    /** @use HasFactory<DailyWorkReportFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'status' => DailyReportStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<DailyWorkReportTask, $this>
     */
    public function reportTasks(): HasMany
    {
        return $this->hasMany(DailyWorkReportTask::class);
    }

    /**
     * Reuses the existing polymorphic approvals table to preserve all review/resubmission cycles.
     *
     * @return MorphMany<Approval, $this>
     */
    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [
            DailyReportStatus::Draft,
            DailyReportStatus::ChangesRequested,
        ], true);
    }
}
