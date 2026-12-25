<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\WorkMode;
use App\Models\AttendanceSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('trackOwn', AttendanceSession::class) ?? false;
    }

    /**
     * Client timestamps and durations are intentionally not accepted.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'work_mode' => ['required', 'string', Rule::in(WorkMode::values())],
        ];
    }
}
