<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProjectMemberRole;
use Database\Factories\ProjectMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id',
    'employee_id',
    'project_role',
    'added_by',
    'joined_at',
    'removed_at',
    'active_flag',
])]
class ProjectMember extends Model
{
    /** @use HasFactory<ProjectMemberFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'project_role' => ProjectMemberRole::class,
            'joined_at' => 'datetime',
            'removed_at' => 'datetime',
            'active_flag' => 'integer',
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
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /**
     * @param  Builder<ProjectMember>  $query
     * @return Builder<ProjectMember>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereNotNull('active_flag');
    }
}
