<?php

namespace App\Http\Requests\CreativeDesk;

use App\Http\Requests\CreativeDesk\Concerns\ValidatesWorksheetSheet;
use App\Models\Content;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWorksheetContentRequest extends FormRequest
{
    use ValidatesWorksheetSheet;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Content|null $content */
        $content = $this->route('content');
        $type = $content?->type;

        $sheetRules = [];
        foreach ($this->sheetRulesForType($type) as $key => $ruleList) {
            $sheetRules[$key] = $key === 'sheet' ? ['sometimes', ...$ruleList] : $ruleList;
        }

        return [
            'title' => ['sometimes', 'required', 'string', 'max:5000'],
            'app' => ['sometimes', 'required', 'string', 'max:64'],
            'type_no' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                Rule::unique('contents', 'type_no')
                    ->where(fn ($query) => $query->where('type', $type))
                    ->ignore($content?->id),
            ],
            'created_date' => ['sometimes', 'required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'production_start_date' => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'priority' => ['sometimes', 'required', 'string', 'max:64'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            ...$sheetRules,
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->exists('type')) {
                    $validator->errors()->add('type', 'Tipe konten tidak dapat diubah setelah konten dibuat.');
                }

                $this->rejectDedicatedEndpointFields($validator, [
                    'pic_account_id',
                    'pic_division_id',
                    'published_date',
                    'talent_name',
                    'link',
                    'link_at',
                    'upload_date',
                    'production_status',
                    'talent_status',
                ]);

                if ($this->exists('app')) {
                    $this->validateActiveOption($validator, 'app', 'app', 'Apps');
                }

                if ($this->exists('priority')) {
                    $this->validateActiveOption($validator, 'priority', 'priority', 'Prioritas');
                }

                /** @var Content|null $content */
                $content = $this->route('content');

                if ($this->exists('sheet')) {
                    $this->validateSheetKeysForType($validator, $content?->type);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul konten wajib diisi.',
            'app.required' => 'Apps wajib dipilih.',
            'type_no.integer' => 'Nomor konten harus berupa angka.',
            'type_no.min' => 'Nomor konten minimal 1.',
            'type_no.unique' => 'Nomor konten sudah digunakan pada tipe yang sama.',
            'created_date.required' => 'Tanggal buat wajib diisi.',
            'created_date.regex' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'created_date.date_format' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'production_start_date.regex' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'production_start_date.date_format' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'priority.required' => 'Prioritas wajib diisi.',
            'sheet.array' => 'Struktur sheet harus berupa objek JSON yang valid.',
        ];
    }
}
