<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueWorklogs\StoreWorklogRequest;
use App\Http\Requests\IssueWorklogs\UpdateWorklogRequest;
use App\Http\Resources\IssueWorklogResource;
use App\Models\Issue;
use App\Models\IssueWorklog;
use App\Models\Project;
use App\Models\User;
use App\Services\Issues\IssueWorklogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorklogController extends Controller
{
    /**
     * List worklogs recorded on an issue (most recent first).
     */
    public function index(Project $project, Issue $issue): AnonymousResourceCollection
    {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('view', $issue);

        $worklogs = $issue->worklogs()
            ->with(['user', 'attachments.uploader'])
            ->orderByDesc('logged_at')
            ->orderByDesc('id')
            ->get();

        return IssueWorklogResource::collection($worklogs);
    }

    /**
     * Record work against an issue.
     */
    public function store(
        StoreWorklogRequest $request,
        Project $project,
        Issue $issue,
        IssueWorklogService $service,
    ): JsonResponse {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('update', $issue);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{minutes: int, logged_at?: string|null, description?: string|null, remaining_estimate_minutes?: int|null, adjust_remaining?: bool} $data */
        $data = $request->validated();
        $worklog = $service->logWork($issue, $actor, $data);

        return (new IssueWorklogResource($worklog))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an existing worklog (author or workspace admin).
     */
    public function update(
        UpdateWorklogRequest $request,
        Project $project,
        Issue $issue,
        IssueWorklog $worklog,
        IssueWorklogService $service,
    ): IssueWorklogResource {
        $this->ensureIssueBelongsToProject($project, $issue);
        abort_unless($worklog->issue_id === $issue->id, 404);
        Gate::authorize('update', $issue);

        /** @var User|null $actor */
        $actor = $request->user();
        abort_unless(
            $actor !== null && ($worklog->user_id === $actor->id || $project->isAdmin($actor)),
            403,
        );

        /** @var array{minutes?: int, logged_at?: string|null, description?: string|null} $data */
        $data = $request->validated();
        $updated = $service->updateWorklog($issue, $worklog, $data);

        return new IssueWorklogResource($updated);
    }

    /**
     * Delete a worklog (author or workspace admin).
     */
    public function destroy(
        Request $request,
        Project $project,
        Issue $issue,
        IssueWorklog $worklog,
        IssueWorklogService $service,
    ): Response {
        $this->ensureIssueBelongsToProject($project, $issue);
        abort_unless($worklog->issue_id === $issue->id, 404);
        Gate::authorize('view', $issue);

        /** @var User|null $actor */
        $actor = $request->user();
        abort_unless(
            $actor !== null && (
                ($worklog->user_id === $actor->id && $project->canEditContent($actor))
                || $project->isAdmin($actor)
            ),
            403,
        );

        $service->deleteWorklog($issue, $worklog);

        return response()->noContent();
    }

    /**
     * Ensure the bound issue belongs to the routed project.
     */
    private function ensureIssueBelongsToProject(Project $project, Issue $issue): void
    {
        abort_unless($issue->project_id === $project->id, 404);
    }
}
