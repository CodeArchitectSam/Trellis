<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\WorklogReportRequest;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Reports\WorklogReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class WorklogReportController extends Controller
{
    /**
     * Return worklog timesheet metrics scoped to a project.
     */
    public function project(
        WorklogReportRequest $request,
        Project $project,
        WorklogReportService $service,
    ): JsonResponse {
        Gate::authorize('view', $project);

        return response()->json([
            'data' => $service->forProject($project, $request->validated()),
        ]);
    }

    /**
     * Return worklog timesheet metrics rolled up across all visible projects in a workspace.
     */
    public function workspace(
        WorklogReportRequest $request,
        Workspace $workspace,
        WorklogReportService $service,
    ): JsonResponse {
        Gate::authorize('view', $workspace);

        /** @var User $viewer */
        $viewer = $request->user();

        return response()->json([
            'data' => $service->forWorkspace($workspace, $viewer, $request->validated()),
        ]);
    }
}
