<?php

namespace App\Http\Requests\CreativeDesk;

use App\Http\Requests\CreativeDesk\Concerns\ValidatesWorksheetSheet;
use App\Models\Account;
use App\Models\Division;
use App\Services\ContentWorkflowService;
use App\Support\CreativeDeskDashboardFilter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWorksheetContentRequest extends FormRequest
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
        $type = is_string($this->input('type')) ? $this->input('type') : null;

        $rules = [
            'title' => ['required', 'string', 'max:5000'],
            'app' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', Rule::in(CreativeDeskDashboardFilter::CONTENT_TYPES)],
            'type_no' => [
                'nullable',
                'integer',
                'min:1',
                Rule::unique('contents', 'type_no')->where(fn ($query) => $query->where('type', $type)),
            ],
            'created_date' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'production_start_date' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            // Statuses default in the service (Status Produksi = Skrip); Status Talent defaults to null (#216).
            'production_status' => ['nullable', 'string', 'max:64'],
            'pic_division_id' => ['required', 'integer', 'min:1'],
            'pic_account_id' => ['required', 'integer', 'min:1'],
            'upload_date' => ['nullable', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/', 'date_format:Y-m-d'],
            'talent_status' => ['nullable', 'string', 'max:64'],
            'priority' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:10000'],
            ...$this->sheetRulesForType($type),
        ];

        return $rules;
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                $this->rejectDedicatedEndpointFields($validator, [
                    'published_date',
                    'talent_name',
                    'link',
                    'link_at',
                ]);

                $type = is_string($this->input('type')) ? $this->input('type') : null;

                $this->validateActiveOption($validator, 'app', 'app', 'Apps');
                if ($this->filled('production_status')) {
                    $this->validateActiveOption($validator, 'production_status', 'creative', 'Status Produksi');
                }

                if ($this->filled('priority')) {
                    $this->validateActiveOption($validator, 'priority', 'priority', 'Prioritas');
                }

                if ($this->input('talent_status') !== null) {
                    $this->validateActiveOption($validator, 'talent_status', 'talent', 'Status Talent');
                }

                $this->validatePic($validator, $workflowService);
                $this->validateSheetKeysForType($validator, $type);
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
            'type.required' => 'Tipe konten wajib dipilih.',
            'type.in' => 'Tipe konten harus Video, Carousel, atau Singlepost.',
            'type_no.integer' => 'Nomor konten harus berupa angka.',
            'type_no.min' => 'Nomor konten minimal 1.',
            'type_no.unique' => 'Nomor konten sudah digunakan pada tipe yang sama.',
            'created_date.regex' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'created_date.date_format' => 'Tanggal buat harus berformat YYYY-MM-DD.',
            'production_start_date.regex' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'production_start_date.date_format' => 'Tanggal rencana mulai produksi harus berformat YYYY-MM-DD.',
            'pic_division_id.required' => 'Divisi PIC wajib dipilih.',
            'pic_division_id.integer' => 'ID divisi PIC tidak valid.',
            'pic_division_id.min' => 'ID divisi PIC tidak valid.',
            'pic_account_id.required' => 'PIC Produksi wajib dipilih.',
            'pic_account_id.integer' => 'ID PIC Produksi tidak valid.',
            'pic_account_id.min' => 'ID PIC Produksi tidak valid.',
            'upload_date.regex' => 'Deadline harus berformat YYYY-MM-DD.',
            'upload_date.date_format' => 'Deadline harus berformat YYYY-MM-DD.',
            'sheet.array' => 'Struktur sheet harus berupa objek JSON yang valid.',
        ];
    }

    /**
     * Same eligibility as PATCH /pic: Marketing or Creative division, active account, account in the chosen division.
     */
    private function validatePic(Validator $validator, ContentWorkflowService $workflowService): void
    {
        $errors = $validator->errors();
        $division = null;

        if (! $errors->has('pic_division_id')) {
            $division = Division::query()->find((int) $this->input('pic_division_id'));

            if ($division === null) {
                $errors->add('pic_division_id', 'Divisi PIC tidak ditemukan.');
            } elseif (! $workflowService->isEligiblePicDivision($division)) {
                $errors->add('pic_division_id', 'Divisi PIC harus berasal dari divisi Marketing atau Creative.');
            }
        }

        if ($errors->has('pic_account_id')) {
            return;
        }

        $account = Account::query()->with('division')->find((int) $this->input('pic_account_id'));

        if ($account === null) {
            $errors->add('pic_account_id', 'Akun PIC Produksi tidak ditemukan.');
        } elseif (! $account->is_active) {
            $errors->add('pic_account_id', 'Akun PIC Produksi tidak aktif dan tidak dapat ditugaskan.');
        } elseif (! $workflowService->isEligiblePicAccount($account)) {
            $errors->add('pic_account_id', 'Akun PIC Produksi harus berasal dari divisi Marketing atau Creative.');
        } elseif ($division !== null && ! $errors->has('pic_division_id') && $account->division_id !== $division->id) {
            $errors->add('pic_account_id', 'PIC Produksi harus berasal dari divisi yang dipilih.');
        }
    }
}
