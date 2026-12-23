<?php

namespace App\Http\Requests\Task;

use App\Models\TaskCategory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class TaskCategoryRequest extends FormRequest
{
    /**
     * Authorization is handled by TaskCategoryPolicy on the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $sometimes = $this->isMethod('PATCH') ? ['sometimes'] : [];

        return [
            'name' => [...$sometimes, 'required', 'string', 'max:100', $this->uniqueName()],
            'description' => [...$sometimes, 'required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'Nama kategori', 'description' => 'Deskripsi'];
    }

    /**
     * Unique regardless of letter case. A deleted category keeps its name, since old tasks still show it.
     */
    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $taken = is_string($value) && TaskCategory::withTrashed()
                ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
                ->whereKeyNot($this->route('category')?->id)
                ->exists();

            if ($taken) {
                $fail('Nama kategori sudah digunakan.');
            }
        };
    }
}
