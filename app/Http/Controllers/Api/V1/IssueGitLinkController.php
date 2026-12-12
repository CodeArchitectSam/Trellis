<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\StoreGitLinkRequest;
use App\Http\Requests\Integrations\UpdateGitLinkRequest;
use App\Http\Resources\IssueExternalLinkResource;
use App\Models\Issue;
use App\Models\IssueExternalLink;
use App\Models\Project;
use App\Models\User;
use App\Services\Automation\AutomationEngine;
use App\Services\Integrations\GitIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class IssueGitLinkController extends Controller
{
    /**
     * Link a GitHub/GitLab PR, MR, commit, or branch to an issue.
     */
    public function store(
        StoreGitLinkRequest $request,
        Project $project,
        Issue $issue,
        GitIntegrationService $service,
    ): JsonResponse {
        abort_unless($issue->project_id === $project->id, 404);
        Gate::authorize('update', $issue);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{provider: string, kind: string, url: string, title?: string|null, external_id?: string|null, status?: string|null, branch_name?: string|null, author_name?: string|null} $data */
        $data = $request->validated();
        $link = $service->linkManual($issue, $actor, $data);

        return (new IssueExternalLinkResource($link))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a linked PR/MR status or title.
     */
    public function update(
        UpdateGitLinkRequest $request,
        Project $project,
        Issue $issue,
        IssueExternalLink $externalLink,
    ): IssueExternalLinkResource {
        abort_unless($issue->project_id === $project->id && $externalLink->issue_id === $issue->id, 404);
        Gate::authorize('update', $issue);

        $wasMerged = $externalLink->status === 'merged';
        $externalLink->update($request->validated());

        if (! $wasMerged && $externalLink->status === 'merged' && in_array($externalLink->kind, ['pull_request', 'merge_request'], true)) {
            app(AutomationEngine::class)->handleGitPrMerged($issue);
        }

        return new IssueExternalLinkResource($externalLink);
    }

    /**
     * Remove a Git external link from an issue.
     */
    public function destroy(
        Project $project,
        Issue $issue,
        IssueExternalLink $externalLink,
    ): Response {
        abort_unless($issue->project_id === $project->id && $externalLink->issue_id === $issue->id, 404);
        Gate::authorize('update', $issue);

        $externalLink->delete();

        return response()->noContent();
    }
}
