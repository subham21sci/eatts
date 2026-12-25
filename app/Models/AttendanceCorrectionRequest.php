<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CorrectionStatus;
use App\Enums\CorrectionType;
use App\Enums\WorkMode;
use Database\Factories\AttendanceCorrectionRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

#[Fillable([
    'attendance_session_id',
    'employee_id',
    'correction_type',
    'original_clock_in_at',
    'original_clock_out_at',
    'original_work_mode',
    'requested_clock_in_at',
    'requested_clock_out_at',
    'requested_work_mode',
    'reason',
    'status',
])]
class AttendanceCorrectionRequest extends Model
{
    /** @use HasFactory<AttendanceCorrectionRequestFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'correction_type' => CorrectionType::class,
            'original_clock_in_at' => 'datetime',
            'original_clock_out_at' => 'datetime',
            'original_work_mode' => WorkMode::class,
            'requested_clock_in_at' => 'datetime',
            'requested_clock_out_at' => 'datetime',
            'requested_work_mode' => WorkMode::class,
            'status' => CorrectionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<AttendanceSession, $this>
     */
    public function attendanceSession(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return MorphOne<Approval, $this>
     */
    public function approval(): MorphOne
    {
        return $this->morphOne(Approval::class, 'approvable');
    }

    /**
     * @param  Builder<AttendanceCorrectionRequest>  $query
     * @return Builder<AttendanceCorrectionRequest>
     */
    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->where('status', CorrectionStatus::Pending->value);
    }
}
