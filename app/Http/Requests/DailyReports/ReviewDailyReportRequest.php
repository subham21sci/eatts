<?php

declare(strict_types=1);

namespace App\Http\Requests\DailyReports;

use App\Enums\ApprovalStatus;
use App\Models\DailyWorkReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewDailyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DailyWorkReport|null $report */
        $report = $this->route('dailyReport');

        return $report !== null && ($this->user()?->can('review', $report) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in([
                ApprovalStatus::Approved->value,
                ApprovalStatus::ChangesRequested->value,
            ])],
            'decision_note' => [
                Rule::requiredIf($this->input('decision') === ApprovalStatus::ChangesRequested->value),
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }
}
