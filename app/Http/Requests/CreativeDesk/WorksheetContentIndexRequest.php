<?php

namespace App\Http\Requests\CreativeDesk;

use App\Services\CreativeDeskDashboardProductionQueueService;
use App\Services\WorksheetContentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WorksheetContentIndexRequest extends CreativeDeskDashboardFilterRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    public const DEADLINE_CATEGORIES = ['upcoming', 'due_today', 'overdue'];

    public const SEARCH_MAX_LENGTH = 100;

    public const PIC_METRICS = ['assigned', 'completed'];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Reuse the shared SAV-16 filter contract and add standard pagination parameters.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            ...parent::rules(),
            'deadline' => ['nullable', 'string', Rule::in([...self::DEADLINE_CATEGORIES, WorksheetContentService::DEADLINE_NONE])],
            'search' => ['nullable', 'string', 'max:'.self::SEARCH_MAX_LENGTH],
            'queue_group' => ['nullable', 'string', Rule::in(array_keys(CreativeDeskDashboardProductionQueueService::GROUP_SEMANTICS))],
            'pic_metric' => ['nullable', 'string', Rule::in(self::PIC_METRICS)],
            'per_page' => ['nullable', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];

        // Overdue is open-ended backwards (SAV-56), so the Dashboard link may send date_to alone.
        if ($this->input('deadline') === 'overdue') {
            $rules['date_from'] = ['bail', 'nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'];
        }

        return $rules;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator) {
                if ($this->filled('deadline') && $this->filled('queue_group')) {
                    $validator->errors()->add('queue_group', 'Pilih salah satu: deadline atau queue_group.');
                }

                if ($this->filled('pic_metric') && ($this->filled('deadline') || $this->filled('queue_group'))) {
                    $validator->errors()->add('pic_metric', 'pic_metric tidak dapat digabung dengan deadline atau queue_group.');
                }
            },
        ];
    }

    public function deadline(): ?string
    {
        $value = $this->validated('deadline');

        return $value !== null ? (string) $value : null;
    }

    /**
     * Title search term; blank counts as no search.
     */
    public function search(): ?string
    {
        $value = trim((string) $this->validated('search'));

        return $value !== '' ? $value : null;
    }

    public function queueGroup(): ?string
    {
        $value = $this->validated('queue_group');

        return $value !== null ? (string) $value : null;
    }

    public function picMetric(): ?string
    {
        $value = $this->validated('pic_metric');

        return $value !== null ? (string) $value : null;
    }

    /**
     * Explicit period sent with a deadline link; null on a side means open-ended. Without any period only the category range applies.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function deadlinePeriod(): array
    {
        if ($this->filled('month')) {
            return [$this->filter()->dateFrom(), $this->filter()->dateTo()];
        }

        return [$this->validated('date_from'), $this->validated('date_to')];
    }

    public function perPage(): int
    {
        $perPage = $this->validated('per_page');

        return $perPage !== null ? (int) $perPage : self::DEFAULT_PER_PAGE;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'search.max' => ':attribute maksimal :max karakter.',
            'per_page.between' => ':attribute harus antara 1 sampai :max.',
            'page.min' => ':attribute minimal 1.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'deadline' => 'Deadline',
            'search' => 'Pencarian judul',
            'queue_group' => 'Kelompok antrean',
            'pic_metric' => 'Metrik PIC Produksi',
            'per_page' => 'Jumlah per halaman',
            'page' => 'Halaman',
        ];
    }
}
