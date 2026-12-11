<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class WorksheetContentDetailResource extends WorksheetContentResource
{
    /**
     * Extend Worksheet fields with existing workflow histories from ContentWorkflowResource.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workflow = ContentWorkflowResource::make($this->resource)->toArray($request);

        return [
            ...parent::toArray($request),
            'assignment_history' => $workflow['assignment_history'],
            'deadline_history' => $workflow['deadline_history'],
            'production_status_history' => $workflow['production_status_history'],
            'published_date_history' => $workflow['published_date_history'],
        ];
    }
}
