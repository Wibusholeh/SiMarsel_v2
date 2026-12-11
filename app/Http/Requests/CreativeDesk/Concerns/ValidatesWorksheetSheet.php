<?php

namespace App\Http\Requests\CreativeDesk\Concerns;

use App\Models\Option;
use Illuminate\Validation\Validator;

trait ValidatesWorksheetSheet
{
    /**
     * Allowed top-level keys inside contents.sheet per content type (aligned with Create Konten FE state.js).
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_SHEET_KEYS = [
        'Video' => ['concept', 'stages', 'caption_tiktok', 'caption_instagram'],
        'Carousel' => ['theme', 'slides', 'caption_instagram'],
        'Singlepost' => ['reference', 'visual_hook', 'image_direction', 'body_cta', 'caption_instagram'],
    ];

    /**
     * Fields owned by dedicated workflow endpoints (SAV-39, SAV-43, SAV-55); PIC goes through /pic so the Posted lock applies.
     *
     * @var array<string, string>
     */
    private const DEDICATED_FIELD_ENDPOINTS = [
        'pic_account_id' => 'PATCH /api/creative-desk/contents/{content}/pic',
        'pic_division_id' => 'PATCH /api/creative-desk/contents/{content}/pic',
        'talent_name' => 'PATCH /api/creative-desk/contents/{content}/talent',
        'link' => 'PATCH /api/creative-desk/contents/{content}/result-link',
        'link_at' => 'PATCH /api/creative-desk/contents/{content}/result-link',
        'upload_date' => 'PATCH /api/creative-desk/contents/{content}/deadline',
        'production_status' => 'PATCH /api/creative-desk/contents/{content}/production-status',
        'talent_status' => 'PATCH /api/creative-desk/contents/{content}/talent-status',
        'published_date' => 'PATCH /api/creative-desk/contents/{content}/production-status',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function sheetRulesForType(?string $type): array
    {
        return match ($type) {
            'Video' => [
                'sheet' => ['nullable', 'array'],
                'sheet.concept' => ['nullable', 'string', 'max:5000'],
                'sheet.stages' => ['nullable', 'array'],
                'sheet.stages.*' => ['array'],
                'sheet.stages.*.id' => ['nullable', 'string', 'max:64'],
                'sheet.stages.*.label' => ['nullable', 'string', 'max:255'],
                'sheet.stages.*.script' => ['nullable', 'string', 'max:10000'],
                'sheet.stages.*.footage_mode' => ['nullable', 'string', 'in:link,file'],
                'sheet.stages.*.footage_url' => ['nullable', 'string', 'max:2048'],
                'sheet.stages.*.footage_name' => ['nullable', 'string', 'max:255'],
                'sheet.stages.*.footage_status' => ['nullable', 'string', 'max:32'],
                'sheet.stages.*.upload_progress' => ['nullable', 'integer', 'between:0,100'],
                'sheet.stages.*.editing_note' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_tiktok' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            'Carousel' => [
                'sheet' => ['nullable', 'array'],
                'sheet.theme' => ['nullable', 'string', 'max:5000'],
                'sheet.slides' => ['nullable', 'array'],
                'sheet.slides.*' => ['array'],
                'sheet.slides.*.id' => ['nullable', 'string', 'max:64'],
                'sheet.slides.*.label' => ['nullable', 'string', 'max:255'],
                'sheet.slides.*.text' => ['nullable', 'string', 'max:10000'],
                'sheet.slides.*.visual_note' => ['nullable', 'string', 'max:5000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            'Singlepost' => [
                'sheet' => ['nullable', 'array'],
                'sheet.reference' => ['nullable', 'string', 'max:5000'],
                'sheet.visual_hook' => ['nullable', 'string', 'max:5000'],
                'sheet.image_direction' => ['nullable', 'string', 'max:5000'],
                'sheet.body_cta' => ['nullable', 'string', 'max:10000'],
                'sheet.caption_instagram' => ['nullable', 'string', 'max:5000'],
            ],
            default => [
                'sheet' => ['nullable', 'array'],
            ],
        };
    }

    /**
     * Reject unexpected top-level sheet keys belonging to other content types.
     */
    protected function validateSheetKeysForType(Validator $validator, ?string $type): void
    {
        if ($type === null || ! isset(self::ALLOWED_SHEET_KEYS[$type])) {
            return;
        }

        $sheet = $this->input('sheet');

        if (! is_array($sheet)) {
            return;
        }

        $allowed = self::ALLOWED_SHEET_KEYS[$type];
        $unexpected = array_values(array_diff(array_keys($sheet), $allowed));

        if ($unexpected !== []) {
            $validator->errors()->add(
                'sheet',
                'Field sheet tidak sesuai untuk tipe '.$type.': '.implode(', ', $unexpected).'.',
            );
        }
    }

    /**
     * @param  list<string>  $fields
     */
    protected function rejectDedicatedEndpointFields(Validator $validator, array $fields): void
    {
        foreach ($fields as $field) {
            if ($this->exists($field)) {
                $endpoint = self::DEDICATED_FIELD_ENDPOINTS[$field];
                $validator->errors()->add(
                    $field,
                    "Field {$field} tidak dapat diubah lewat endpoint ini; gunakan {$endpoint}.",
                );
            }
        }
    }

    protected function validateActiveOption(Validator $validator, string $field, string $optionKey, string $label): void
    {
        if ($validator->errors()->has($field)) {
            return;
        }

        $value = $this->input($field);

        if ($value === null) {
            return;
        }

        $exists = Option::query()
            ->where('id', (string) $value)
            ->where('key', $optionKey)
            ->where('archived', false)
            ->exists();

        if (! $exists) {
            $validator->errors()->add($field, "{$label} tidak valid; pilih opsi aktif yang tersedia.");
        }
    }
}
