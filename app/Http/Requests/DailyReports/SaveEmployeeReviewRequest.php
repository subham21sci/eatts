<?php

declare(strict_types=1);

namespace App\Http\Requests\DailyReports;

use App\Models\DailyWorkReport;
use Illuminate\Foundation\Http\FormRequest;

class SaveEmployeeReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DailyWorkReport|null $report */
        $report = $this->route('dailyReport');

        return $report !== null && ($this->user()?->can('update', $report) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'employee_explanation' => ['nullable', 'string', 'max:5000'],
            'blockers' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'correction_request_note' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
