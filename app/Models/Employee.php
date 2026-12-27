<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkMode;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'department_id',
    'manager_id',
    'employee_code',
    'job_title',
    'default_work_mode',
    'joined_on',
    'is_active',
    'deactivated_at',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_work_mode' => WorkMode::class,
            'joined_on' => 'date',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    /**
     * @return HasMany<AttendanceSession, $this>
     */
    public function attendanceSessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class);
    }

    /**
     * @return HasOne<AttendanceSession, $this>
     */
    public function activeAttendanceSession(): HasOne
    {
        return $this->hasOne(AttendanceSession::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<BreakSession, $this>
     */
    public function breakSessions(): HasMany
    {
        return $this->hasMany(BreakSession::class);
    }

    /**
     * @return HasMany<AttendanceCorrectionRequest, $this>
     */
    public function attendanceCorrectionRequests(): HasMany
    {
        return $this->hasMany(AttendanceCorrectionRequest::class);
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * @return HasMany<ProjectMember, $this>
     */
    public function activeProjectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<TaskAssignment, $this>
     */
    public function taskAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class);
    }

    /**
     * @return HasMany<TaskAssignment, $this>
     */
    public function activeTaskAssignments(): HasMany
    {
        return $this->hasMany(TaskAssignment::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<TaskTimeSession, $this>
     */
    public function taskTimeSessions(): HasMany
    {
        return $this->hasMany(TaskTimeSession::class);
    }

    /**
     * @return HasOne<TaskTimeSession, $this>
     */
    public function activeTaskTimer(): HasOne
    {
        return $this->hasOne(TaskTimeSession::class)->whereNotNull('active_flag');
    }

    /**
     * @return HasMany<DailyWorkReport, $this>
     */
    public function dailyWorkReports(): HasMany
    {
        return $this->hasMany(DailyWorkReport::class);
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
