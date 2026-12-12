<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Http\Resources\IssueResource;
use App\Http\Resources\ProjectResource;
use App\Models\Issue;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Search\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SearchController extends Controller
{
    /**
     * Search projects and issues across the authenticated user's workspaces.
     */
    public function __invoke(SearchRequest $request, GlobalSearchService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{q: string, workspace_id?: int|string|null, limit?: int|string|null} $validated */
        $validated = $request->validated();

        $workspace = null;

        if (isset($validated['workspace_id'])) {
            $workspace = Workspace::query()->findOrFail((int) $validated['workspace_id']);
            Gate::authorize('view', $workspace);
        }

        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 12;
        $results = $service->search($user, $validated['q'], $workspace, $limit);

        return response()->json([
            'data' => [
                'projects' => ProjectResource::collection($results['projects'])->resolve($request),
                'issues' => $results['issues']
                    ->map(function (Issue $issue) use ($request): array {
                        $payload = (new IssueResource($issue))->resolve($request);
                        $payload['project'] = [
                            'id' => $issue->project->id,
                            'workspace_id' => $issue->project->workspace_id,
                            'name' => $issue->project->name,
                            'key' => $issue->project->key,
                        ];

                        return $payload;
                    })
                    ->values()
                    ->all(),
            ],
        ]);
    }
}
