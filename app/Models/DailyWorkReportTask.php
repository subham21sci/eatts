<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'daily_work_report_id',
    'task_id',
    'summary',
])]
class DailyWorkReportTask extends Model
{
    /**
     * @return BelongsTo<DailyWorkReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(DailyWorkReport::class, 'daily_work_report_id');
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
