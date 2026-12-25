<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\WorkMode;
use Database\Factories\AttendanceSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'employee_id',
    'work_date',
    'work_mode',
    'status',
    'clocked_in_at',
    'clocked_out_at',
    'total_break_seconds',
    'net_work_seconds',
    'active_flag',
])]
class AttendanceSession extends Model
{
    /** @use HasFactory<AttendanceSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'work_mode' => WorkMode::class,
            'status' => AttendanceStatus::class,
            'clocked_in_at' => 'datetime',
            'clocked_out_at' => 'datetime',
            'total_break_seconds' => 'integer',
            'net_work_seconds' => 'integer',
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
     * @return HasMany<BreakSession, $this>
     */
    public function breaks(): HasMany
    {
        return $this->hasMany(BreakSession::class);
    }

    /**
     * @return HasOne<BreakSession, $this>
     */
    public function activeBreak(): HasOne
    {
        return $this->hasOne(BreakSession::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<AttendanceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class);
    }

    /**
     * @return HasMany<AttendanceCorrectionRequest, $this>
     */
    public function correctionRequests(): HasMany
    {
        return $this->hasMany(AttendanceCorrectionRequest::class);
    }

    /**
     * @param  Builder<AttendanceSession>  $query
     * @return Builder<AttendanceSession>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereNotNull('active_flag');
    }
}
