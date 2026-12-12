<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueComments\StoreIssueCommentRequest;
use App\Http\Requests\IssueComments\UpdateIssueCommentRequest;
use App\Http\Resources\IssueCommentResource;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Project;
use App\Models\User;
use App\Services\Integrations\WebhookDispatcher;
use App\Services\Notifications\IssueNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class IssueCommentController extends Controller
{
    /**
     * List the comments on an issue in chronological order.
     */
    public function index(Project $project, Issue $issue): AnonymousResourceCollection
    {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('view', $issue);

        return IssueCommentResource::collection(
            $issue->comments()->with(['user', 'reactions.user', 'attachments.uploader'])->orderBy('created_at')->orderBy('id')->get(),
        );
    }

    /**
     * Add a comment to an issue.
     */
    public function store(
        StoreIssueCommentRequest $request,
        Project $project,
        Issue $issue,
        IssueNotificationService $notifications,
    ): JsonResponse {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('update', $issue);

        /** @var array{body: string, parent_id?: int|null} $data */
        $data = $request->validated();

        /** @var User|null $actor */
        $actor = $request->user();

        /** @var IssueComment $comment */
        $comment = $issue->comments()->create([
            'user_id' => $actor?->id,
            'parent_id' => $data['parent_id'] ?? null,
            'body' => $data['body'],
        ]);

        $notifications->notifyCommentAdded($issue, $actor, $comment->body);

        app(WebhookDispatcher::class)->dispatchProjectEvent($project, 'comment.created', [
            'issue_id' => $issue->id,
            'key' => $project->key.'-'.$issue->issue_number,
            'comment_id' => $comment->id,
            'body' => $comment->body,
            'author_id' => $actor?->id,
        ]);

        return (new IssueCommentResource($comment->load(['user', 'reactions.user'])))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Edit an existing issue comment (author only).
     */
    public function update(
        UpdateIssueCommentRequest $request,
        Project $project,
        Issue $issue,
        IssueComment $comment,
        IssueNotificationService $notifications,
    ): IssueCommentResource {
        $this->ensureIssueBelongsToProject($project, $issue);
        abort_unless($comment->issue_id === $issue->id, 404);
        Gate::authorize('update', $issue);
        abort_unless($comment->user_id === $request->user()?->id, 403);

        /** @var array{body: string} $data */
        $data = $request->validated();
        $previousBody = $comment->body;
        $comment->update(['body' => $data['body']]);

        /** @var User|null $actor */
        $actor = $request->user();
        $notifications->notifyNewlyMentioned($issue, $actor, 'comment', $comment->body, $previousBody);

        return new IssueCommentResource($comment->load(['user', 'reactions.user']));
    }

    /**
     * Delete a comment (author or workspace admin).
     */
    public function destroy(
        \Illuminate\Http\Request $request,
        Project $project,
        Issue $issue,
        IssueComment $comment,
    ): Response {
        $this->ensureIssueBelongsToProject($project, $issue);
        abort_unless($comment->issue_id === $issue->id, 404);
        Gate::authorize('view', $issue);

        /** @var User|null $user */
        $user = $request->user();
        abort_unless(
            $user !== null && (
                ($comment->user_id === $user->id && $project->canEditContent($user))
                || $project->isAdmin($user)
            ),
            403,
        );

        $comment->delete();

        return response()->noContent();
    }

    /**
     * Ensure the bound issue actually belongs to the routed project.
     */
    private function ensureIssueBelongsToProject(Project $project, Issue $issue): void
    {
        abort_unless($issue->project_id === $project->id, 404);
    }
}
