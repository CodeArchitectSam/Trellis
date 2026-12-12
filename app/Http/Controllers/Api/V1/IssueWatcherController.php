<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Issues\StoreWatcherRequest;
use App\Http\Resources\UserResource;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IssueWatcherController extends Controller
{
    /**
     * Watch an issue (current user by default, or an invited teammate).
     */
    public function store(
        StoreWatcherRequest $request,
        Project $project,
        Issue $issue,
    ): JsonResponse {
        abort_unless($issue->project_id === $project->id, 404);
        Gate::authorize('view', $issue);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{user_id?: int|null} $data */
        $data = $request->validated();
        $targetUserId = $data['user_id'] ?? $actor->id;

        if ($targetUserId !== $actor->id) {
            Gate::authorize('update', $issue);
        }

        $issue->watchers()->syncWithoutDetaching([$targetUserId]);

        return $this->watchersPayload($issue, $actor);
    }

    /**
     * Stop watching an issue or remove a watcher (self or workspace admin).
     */
    public function destroy(
        Request $request,
        Project $project,
        Issue $issue,
        User $user,
    ): JsonResponse {
        abort_unless($issue->project_id === $project->id, 404);
        Gate::authorize('view', $issue);

        /** @var User $actor */
        $actor = $request->user();

        abort_unless(
            $actor->id === $user->id || $project->isAdmin($actor),
            403,
        );

        $issue->watchers()->detach($user->id);

        return $this->watchersPayload($issue, $actor);
    }

    /**
     * Return the refreshed watcher roster and current user's watch status.
     */
    private function watchersPayload(Issue $issue, User $actor): JsonResponse
    {
        $watchers = $issue->watchers()->orderBy('users.name')->get();

        return response()->json([
            'data' => UserResource::collection($watchers),
            'meta' => [
                'watchers_count' => $watchers->count(),
                'is_watching' => $watchers->contains('id', $actor->id),
            ],
        ]);
    }
}
