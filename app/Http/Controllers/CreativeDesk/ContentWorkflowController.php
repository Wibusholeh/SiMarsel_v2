<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\PicCandidatesRequest;
use App\Http\Requests\CreativeDesk\UpdateContentDeadlineRequest;
use App\Http\Requests\CreativeDesk\UpdateContentPicRequest;
use App\Http\Requests\CreativeDesk\UpdateContentProductionStatusRequest;
use App\Http\Requests\CreativeDesk\UpdateContentResultLinkRequest;
use App\Http\Requests\CreativeDesk\UpdateContentTalentRequest;
use App\Http\Requests\CreativeDesk\UpdateContentTalentStatusRequest;
use App\Http\Resources\ContentPicCandidateResource;
use App\Http\Resources\ContentWorkflowResource;
use App\Models\Content;
use App\Services\ContentWorkflowService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContentWorkflowController extends Controller
{
    public function __construct(private ContentWorkflowService $workflowService) {}

    public function picCandidates(PicCandidatesRequest $request): AnonymousResourceCollection
    {
        $divisionId = $request->validated('division_id');

        return ContentPicCandidateResource::collection(
            $this->workflowService->picCandidates($divisionId === null ? null : (int) $divisionId),
        );
    }

    public function show(Content $content): ContentWorkflowResource
    {
        return ContentWorkflowResource::make(
            $this->workflowService->show($content),
        );
    }

    public function updatePic(UpdateContentPicRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->assignPic(
            $content,
            (int) $request->validated('pic_division_id'),
            (int) $request->validated('pic_account_id'),
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateTalent(UpdateContentTalentRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateTalent(
            $content,
            $request->validated('talent_name'),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateResultLink(UpdateContentResultLinkRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateResultLink(
            $content,
            $request->validated('link'),
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateDeadline(UpdateContentDeadlineRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateDeadline(
            $content,
            $request->validated('upload_date'),
            $request->validated('reason'),
            $request->user(),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateProductionStatus(UpdateContentProductionStatusRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateProductionStatus(
            $content,
            $request->validated('production_status'),
            $request->user(),
            $request->validated('published_date'),
        );

        return ContentWorkflowResource::make($updated);
    }

    public function updateTalentStatus(UpdateContentTalentStatusRequest $request, Content $content): ContentWorkflowResource
    {
        $updated = $this->workflowService->updateTalentStatus(
            $content,
            $request->validated('talent_status'),
        );

        return ContentWorkflowResource::make($updated);
    }
}
