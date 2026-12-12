<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Reports\ProjectReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProjectReportController extends Controller
{
    /**
     * Return sprint burndown, velocity, and project summary analytics.
     */
    public function show(
        Request $request,
        Project $project,
        ProjectReportService $service,
    ): JsonResponse {
        Gate::authorize('view', $project);

        $sprintId = $request->query('sprint_id');
        $resolvedSprintId = is_numeric($sprintId) ? (int) $sprintId : null;
        $daysRaw = $request->query('days');
        $days = is_numeric($daysRaw) ? max(7, min(90, (int) $daysRaw)) : 30;

        return response()->json([
            'data' => $service->build($project, $resolvedSprintId, $days),
        ]);
    }
}
