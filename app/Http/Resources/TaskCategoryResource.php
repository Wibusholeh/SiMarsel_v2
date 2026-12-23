<?php

namespace App\Http\Resources;

use App\Models\TaskCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaskCategory
 */
class TaskCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canUpdate = $request->user()->can('update', $this->resource);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'is_used' => $this->resource->isUsed(),
            'can_edit' => $canUpdate,
            'can_delete' => $request->user()->can('delete', $this->resource),
            'can_activate' => $canUpdate && ! $this->is_active,
            'can_deactivate' => $canUpdate && $this->is_active,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
