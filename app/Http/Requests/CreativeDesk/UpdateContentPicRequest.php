<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Services\ContentWorkflowService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContentPicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pic_division_id' => ['required', 'integer', 'min:1'],
            'pic_account_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(ContentWorkflowService $workflowService): array
    {
        return [
            function (Validator $validator) use ($workflowService): void {
                $division = null;

                if (! $validator->errors()->has('pic_division_id')) {
                    $division = Division::query()->find((int) $this->input('pic_division_id'));

                    if ($division === null) {
                        $validator->errors()->add('pic_division_id', 'Divisi PIC tidak ditemukan.');
                    } elseif (! $workflowService->isEligiblePicDivision($division)) {
                        $validator->errors()->add('pic_division_id', 'Divisi PIC harus berasal dari divisi Marketing atau Creative.');
                    }
                }

                if ($validator->errors()->has('pic_account_id')) {
                    return;
                }

                $picId = (int) $this->input('pic_account_id');
                $account = Account::query()->with('division')->find($picId);

                if ($account === null) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi tidak ditemukan.');

                    return;
                }

                if (! $account->is_active) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi tidak aktif dan tidak dapat ditugaskan.');

                    return;
                }

                if (! $workflowService->isEligiblePicAccount($account)) {
                    $validator->errors()->add('pic_account_id', 'Akun PIC Produksi harus berasal dari divisi Marketing atau Creative.');

                    return;
                }

                if (! $validator->errors()->has('pic_division_id') && $division !== null && $account->division_id !== $division->id) {
                    $validator->errors()->add('pic_account_id', 'PIC Produksi harus berasal dari divisi yang dipilih.');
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
            'pic_division_id.required' => 'Divisi PIC wajib dipilih.',
            'pic_division_id.integer' => 'ID divisi PIC tidak valid.',
            'pic_division_id.min' => 'ID divisi PIC tidak valid.',
            'pic_account_id.required' => 'PIC Produksi wajib dipilih.',
            'pic_account_id.integer' => 'ID PIC Produksi tidak valid.',
            'pic_account_id.min' => 'ID PIC Produksi tidak valid.',
        ];
    }
}
