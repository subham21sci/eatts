<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Enums\BreakType;
use App\Models\AttendanceSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartBreakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('trackOwn', AttendanceSession::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'break_type' => ['required', 'string', Rule::in(BreakType::values())],
        ];
    }
}
