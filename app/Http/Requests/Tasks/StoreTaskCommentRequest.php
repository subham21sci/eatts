<?php

declare(strict_types=1);

namespace App\Http\Requests\Tasks;

use App\Enums\TaskCommentType;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Task|null $task */
        $task = $this->route('task');

        return $task !== null && ($this->user()?->can('comment', $task) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'comment_type' => ['required', 'string', Rule::in(TaskCommentType::values())],
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ];
    }
}
