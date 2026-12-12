<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\IssueLinkType;
use App\Http\Controllers\Controller;
use App\Http\Requests\IssueLinks\StoreIssueLinkRequest;
use App\Models\Issue;
use App\Models\IssueLink;
use App\Models\Project;
use App\Models\User;
use App\Services\Issues\IssueLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class IssueLinkController extends Controller
{
    /**
     * Link two issues in the project.
     */
    public function store(
        StoreIssueLinkRequest $request,
        Project $project,
        Issue $issue,
        IssueLinkService $service,
    ): JsonResponse {
        abort_unless($issue->project_id === $project->id, 404);
        Gate::authorize('update', $issue);

        /** @var User $user */
        $user = $request->user();

        /** @var array{target_issue_id: int, type: string} $data */
        $data = $request->validated();
        $requestedType = IssueLinkType::from($data['type']);

        $link = $service->create(
            $project,
            $issue,
            (int) $data['target_issue_id'],
            $requestedType,
            $user,
        );

        $link->load([
            'sourceIssue.project',
            'sourceIssue.status',
            'targetIssue.project',
            'targetIssue.status',
        ]);

        $linked = $link->source_issue_id === $issue->id
            ? $link->targetIssue
            : $link->sourceIssue;
        $displayType = $link->source_issue_id === $issue->id
            ? $link->type->value
            : $link->type->inverse()->value;

        return response()->json([
            'data' => [
                'id' => $link->id,
                'type' => $displayType,
                'issue' => [
                    'id' => $linked->id,
                    'key' => $linked->project->key.'-'.$linked->issue_number,
                    'title' => $linked->title,
                    'type' => $linked->type->value,
                    'priority' => $linked->priority->value,
                    'status_id' => $linked->status_id,
                    'status' => $linked->status,
                ],
            ],
        ], 201);
    }

    /**
     * Remove a link between two issues.
     */
    public function destroy(Project $project, Issue $issue, IssueLink $link): Response
    {
        abort_unless($issue->project_id === $project->id, 404);
        abort_unless($link->project_id === $project->id, 404);
        abort_unless(
            $link->source_issue_id === $issue->id || $link->target_issue_id === $issue->id,
            404,
        );
        Gate::authorize('update', $issue);

        $link->delete();

        return response()->noContent();
    }
}
