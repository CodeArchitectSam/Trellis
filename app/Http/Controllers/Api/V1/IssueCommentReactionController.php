<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueComments\ToggleReactionRequest;
use App\Http\Resources\IssueCommentResource;
use App\Models\Issue;
use App\Models\IssueComment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class IssueCommentReactionController extends Controller
{
    /**
     * Toggle an emoji reaction on an issue comment and return the updated comment.
     */
    public function __invoke(
        ToggleReactionRequest $request,
        Project $project,
        Issue $issue,
        IssueComment $comment,
    ): IssueCommentResource {
        abort_unless($issue->project_id === $project->id && $comment->issue_id === $issue->id, 404);
        Gate::authorize('view', $issue);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{emoji: string} $data */
        $data = $request->validated();

        $existing = $comment->reactions()
            ->where('user_id', $actor->id)
            ->where('emoji', $data['emoji'])
            ->first();

        if ($existing !== null) {
            $existing->delete();
        } else {
            $comment->reactions()->create([
                'user_id' => $actor->id,
                'emoji' => $data['emoji'],
            ]);
        }

        return new IssueCommentResource($comment->load(['user', 'reactions.user']));
    }
}
