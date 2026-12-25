<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BreakType;
use Database\Factories\BreakSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attendance_session_id',
    'employee_id',
    'break_type',
    'started_at',
    'ended_at',
    'duration_seconds',
    'active_flag',
])]
class BreakSession extends Model
{
    /** @use HasFactory<BreakSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'break_type' => BreakType::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'duration_seconds' => 'integer',
            'active_flag' => 'integer',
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
     * @param  Builder<BreakSession>  $query
     * @return Builder<BreakSession>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereNotNull('active_flag');
    }
}
