<?php

declare(strict_types=1);

namespace App\Http\Requests\TimeTracking;

use App\Models\TaskTimeSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartTaskTimerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('trackOwn', TaskTimeSession::class) ?? false;
    }

    /**
     * Client timestamps and durations are intentionally rejected/ignored.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'task_id' => ['required', 'integer', Rule::exists('tasks', 'id')],
        ];
    }
}
