<?php

namespace App\Http\Controllers\CreativeDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest;
use App\Http\Resources\CreativeDeskDashboardPicContributionResource;
use App\Services\CreativeDeskDashboardPicContributionService;

class CreativeDeskDashboardPicContributionController extends Controller
{
    public function __construct(private CreativeDeskDashboardPicContributionService $contributionService) {}

    public function __invoke(CreativeDeskDashboardFilterRequest $request): CreativeDeskDashboardPicContributionResource
    {
        return CreativeDeskDashboardPicContributionResource::make(
            $this->contributionService->summary($request->filter()),
        );
    }
}
