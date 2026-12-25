<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\CorrectionType;
use App\Enums\WorkMode;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var AttendanceSession|null $session */
        $session = $this->route('attendanceSession');

        return $session !== null
            && ($this->user()?->can('requestFor', [AttendanceCorrectionRequest::class, $session]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'correction_type' => ['required', 'string', Rule::in(CorrectionType::values())],
            'requested_clock_in_at' => ['nullable', 'date'],
            'requested_clock_out_at' => ['nullable', 'date'],
            'requested_work_mode' => ['nullable', 'string', Rule::in(WorkMode::values())],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('correction_type')) {
                    return;
                }

                $type = $this->string('correction_type')->toString();

                if ($type === CorrectionType::ClockIn->value && ! $this->filled('requested_clock_in_at')) {
                    $validator->errors()->add('requested_clock_in_at', 'Please provide the requested clock-in date and time.');
                }

                if ($type === CorrectionType::ClockOut->value && ! $this->filled('requested_clock_out_at')) {
                    $validator->errors()->add('requested_clock_out_at', 'Please provide the requested clock-out date and time.');
                }

                if ($type === CorrectionType::WorkMode->value && ! $this->filled('requested_work_mode')) {
                    $validator->errors()->add('requested_work_mode', 'Please select the requested work mode.');
                }

                if (
                    $type === CorrectionType::FullSession->value
                    && ! $this->filled('requested_clock_in_at')
                    && ! $this->filled('requested_clock_out_at')
                    && ! $this->filled('requested_work_mode')
                ) {
                    $validator->errors()->add('correction_type', 'Provide at least one updated field for a full session correction.');
                }
            },
        ];
    }
}
