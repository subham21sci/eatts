<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\ApprovalStatus;
use App\Models\AttendanceCorrectionRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecideCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var AttendanceCorrectionRequest|null $correction */
        $correction = $this->route('correction');

        return $correction !== null
            && ($this->user()?->can('review', $correction) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in([
                ApprovalStatus::Approved->value,
                ApprovalStatus::Rejected->value,
            ])],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
