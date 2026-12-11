<?php

namespace App\Http\Requests\CreativeDesk;

use App\Models\Option;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateContentProductionStatusRequest extends FormRequest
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
            'production_status' => ['required', 'string', 'max:64'],
            'published_date' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('production_status')) {
                    return;
                }

                $statusId = (string) $this->input('production_status');

                $option = Option::query()
                    ->where('id', $statusId)
                    ->where('key', 'creative')
                    ->where('archived', false)
                    ->first();

                if ($option === null) {
                    $validator->errors()->add('production_status', 'Status Produksi tidak valid; pilih opsi Status Produksi aktif yang tersedia.');

                    return;
                }

                $isPosted = $option->id === 'creative:7' || (string) $option->semantic === 'Posted';

                if (! $isPosted) {
                    if ($this->exists('published_date')) {
                        $validator->errors()->add('published_date', 'Tanggal publikasi hanya boleh dikirim saat Status Produksi diubah ke Posted.');
                    }

                    return;
                }

                if ($validator->errors()->has('published_date')) {
                    return;
                }

                $rawDate = $this->input('published_date');

                if ($rawDate === null || trim((string) $rawDate) === '') {
                    $validator->errors()->add('published_date', 'Tanggal publikasi wajib diisi saat Status Produksi diubah ke Posted.');

                    return;
                }

                $rawDate = (string) $rawDate;
                $parsed = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) === 1
                    ? CarbonImmutable::createFromFormat('!Y-m-d', $rawDate, 'Asia/Jakarta')
                    : false;

                if ($parsed === false || $parsed->format('Y-m-d') !== $rawDate) {
                    $validator->errors()->add('published_date', 'Tanggal publikasi harus berformat YYYY-MM-DD yang valid.');

                    return;
                }

                $todayWib = now()->setTimezone('Asia/Jakarta')->toDateString();

                if ($rawDate > $todayWib) {
                    $validator->errors()->add('published_date', 'Tanggal publikasi tidak boleh di masa depan (WIB).');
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
            'production_status.required' => 'Status Produksi wajib diisi.',
            'production_status.string' => 'Status Produksi harus berupa ID opsi yang valid.',
            'production_status.max' => 'ID Status Produksi terlalu panjang.',
            'published_date.string' => 'Tanggal publikasi harus berupa teks berformat YYYY-MM-DD.',
        ];
    }
}
