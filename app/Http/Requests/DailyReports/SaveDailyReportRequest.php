<?php

declare(strict_types=1);

namespace App\Http\Requests\DailyReports;

use App\Models\DailyWorkReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDailyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DailyWorkReport|null $report */
        $report = $this->route('dailyReport');

        if ($report !== null) {
            return $this->user()?->can('update', $report) ?? false;
        }

        return $this->user()?->can('create', DailyWorkReport::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var DailyWorkReport|null $report */
        $report = $this->route('dailyReport');

        return [
            'work_date' => [$report === null ? 'required' : 'sometimes', 'date'],
            'completed_work' => ['nullable', 'string', 'max:5000'],
            'work_in_progress' => ['nullable', 'string', 'max:5000'],
            'pending_work' => ['nullable', 'string', 'max:5000'],
            'blockers' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'tasks' => ['nullable', 'array'],
            'tasks.*.task_id' => ['required', 'integer', Rule::exists('tasks', 'id')],
            'tasks.*.summary' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
