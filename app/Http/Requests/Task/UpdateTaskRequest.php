<?php

namespace App\Http\Requests\Task;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Exceptions\TaskVersionConflictException;
use App\Models\Task;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends StoreTaskRequest
{
    /**
     * Only the fields that are sent are validated and changed. version is the task version the edit
     * was based on; who may change which field, and the status workflow, are checked by TaskService.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $this->rejectStaleVersion();

        return [
            'version' => ['required', 'integer', $this->notBoolean(), 'min:1'],
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // A task keeps a category that was deactivated or deleted since; only a newly chosen one must be active.
            'category_id' => ['sometimes', Rule::requiredIf($this->task()->category_id !== null), 'nullable', 'integer', $this->notBoolean(),
                ...($this->categoryChanged() ? [$this->selectableCategory()] : [])],
            'category_other_description' => [
                Rule::requiredIf(($this->categoryChanged() || $this->has('category_other_description'))
                    && $this->isOtherCategory($this->has('category_id') ? $this->input('category_id') : $this->task()->category_id)),
                'nullable', 'string', 'max:1000',
            ],
            'division_id' => ['sometimes', 'required', 'integer', Rule::exists('divisions', 'id')],
            'platform_id' => ['sometimes', 'nullable', 'integer', Rule::exists('platforms', 'id')],
            'priority' => ['sometimes', 'required', Rule::in(array_column(TaskPriority::cases(), 'value'))],
            'status' => ['sometimes', 'required', Rule::in(array_column(TaskStatus::cases(), 'value'))],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'deadline' => [
                'bail',
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                // An existing deadline that has already passed may stay; only a new deadline must not be in the past.
                ...($this->deadlineChanged() ? ['after_or_equal:today'] : []),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'version.required' => 'Versi tugas wajib dikirim. Muat ulang detail tugas.',
            'version.integer' => 'Versi tugas tidak valid. Muat ulang detail tugas.',
            'version.min' => 'Versi tugas tidak valid. Muat ulang detail tugas.',
            'status.in' => ':attribute tidak valid.',
            'deadline.after_or_equal' => 'Deadline tidak boleh sebelum hari ini.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'status' => 'Status',
        ];
    }

    /**
     * Checks that combine sent values with the task's current ones.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $errors = $validator->errors();

                if (! $errors->hasAny(['start_date', 'deadline']) && $this->hasAny(['start_date', 'deadline'])) {
                    $startDate = $this->has('start_date') ? $this->input('start_date') : $this->task()->start_date?->toDateString();
                    $deadline = $this->has('deadline') ? $this->input('deadline') : $this->task()->deadline?->toDateString();

                    if ($startDate !== null && $deadline !== null && $deadline < $startDate) {
                        $errors->add('deadline', 'Deadline tidak boleh sebelum tanggal mulai.');
                    }
                }
            },
        ];
    }

    /**
     * A stale edit is a conflict even when its old values would no longer pass validation. TaskService repeats
     * the check under a row lock.
     *
     * @throws TaskVersionConflictException
     */
    private function rejectStaleVersion(): void
    {
        $version = $this->input('version');

        if (! is_bool($version) && filter_var($version, FILTER_VALIDATE_INT) >= 1 && (int) $version !== $this->task()->version) {
            throw new TaskVersionConflictException($this->task()->version);
        }
    }

    private function categoryChanged(): bool
    {
        return $this->filled('category_id') && is_scalar($this->input('category_id')) && (string) $this->input('category_id') !== (string) $this->task()->category_id;
    }

    private function deadlineChanged(): bool
    {
        return $this->filled('deadline') && $this->input('deadline') !== $this->task()->deadline?->toDateString();
    }

    private function task(): Task
    {
        return $this->route('task');
    }
}
