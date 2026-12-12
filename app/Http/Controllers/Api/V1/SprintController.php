<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StatusCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sprints\CompleteSprintRequest;
use App\Http\Requests\Sprints\StoreSprintRequest;
use App\Http\Requests\Sprints\UpdateSprintRequest;
use App\Http\Resources\SprintResource;
use App\Models\Project;
use App\Models\Sprint;
use App\Services\Sprints\SprintService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SprintController extends Controller
{
    /**
     * List the project's sprints, active first, then planned, then completed.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return SprintResource::collection(
            $project->sprints()
                ->withIssueCounts()
                ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'planned' THEN 1 ELSE 2 END")
                ->orderBy('starts_at')
                ->orderBy('id')
                ->get(),
        );
    }

    /**
     * Create a planned sprint for a project.
     */
    public function store(
        StoreSprintRequest $request,
        Project $project,
        SprintService $service,
    ): JsonResponse {
        Gate::authorize('update', $project);

        /** @var array{name: string, starts_at?: string|null, ends_at?: string|null} $data */
        $data = $request->validated();

        $sprint = $service->create($project, $data);

        return (new SprintResource($this->loadCounts($sprint)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Rename a sprint or change its planned dates.
     */
    public function update(
        UpdateSprintRequest $request,
        Project $project,
        Sprint $sprint,
        SprintService $service,
    ): SprintResource {
        Gate::authorize('update', $project);
        $this->ensureSprintBelongsToProject($project, $sprint);

        /** @var array{name?: string, starts_at?: string|null, ends_at?: string|null} $data */
        $data = $request->validated();

        $sprint = $service->update($sprint, $data);

        return new SprintResource($this->loadCounts($sprint));
    }

    /**
     * Start a planned sprint for the project.
     */
    public function start(
        Project $project,
        Sprint $sprint,
        SprintService $service,
    ): SprintResource {
        Gate::authorize('update', $project);
        $this->ensureSprintBelongsToProject($project, $sprint);

        $sprint = $service->start($sprint);

        return new SprintResource($this->loadCounts($sprint));
    }

    /**
     * Complete an active sprint and relocate its unfinished issues.
     */
    public function complete(
        CompleteSprintRequest $request,
        Project $project,
        Sprint $sprint,
        SprintService $service,
    ): JsonResponse {
        Gate::authorize('update', $project);
        $this->ensureSprintBelongsToProject($project, $sprint);

        /** @var array{move_incomplete_to: string} $data */
        $data = $request->validated();

        $result = $service->complete($sprint, $data['move_incomplete_to']);

        return response()->json([
            'data' => new SprintResource($this->loadCounts($result['sprint'])),
            'meta' => [
                'moved_issues' => $result['moved_issues'],
                'target_sprint' => $result['target'] === null
                    ? null
                    : new SprintResource($this->loadCounts($result['target'])),
            ],
        ]);
    }

    /**
     * Delete a planned or completed sprint.
     */
    public function destroy(
        Project $project,
        Sprint $sprint,
        SprintService $service,
    ): Response {
        Gate::authorize('update', $project);
        $this->ensureSprintBelongsToProject($project, $sprint);

        $service->delete($sprint);

        return response()->noContent();
    }

    /**
     * Attach the total and completed issue counts to a sprint.
     */
    private function loadCounts(Sprint $sprint): Sprint
    {
        return $sprint->loadCount([
            'issues as issues_count',
            'issues as completed_issues_count' => fn ($query) => $query->whereHas(
                'status',
                fn ($query) => $query->where('category', StatusCategory::Done->value),
            ),
        ]);
    }

    /**
     * Ensure the bound sprint actually belongs to the routed project.
     */
    private function ensureSprintBelongsToProject(Project $project, Sprint $sprint): void
    {
        abort_unless($sprint->project_id === $project->id, 404);
    }
}
