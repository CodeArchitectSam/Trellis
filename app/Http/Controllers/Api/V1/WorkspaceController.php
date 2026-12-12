<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\StoreWorkspaceRequest;
use App\Http\Requests\Workspaces\UpdateWorkspaceRequest;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkspaceController extends Controller
{
    use ResolvesPagination;

    /**
     * List the workspaces the authenticated user belongs to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $workspaces = Workspace::query()
            ->whereRelation('memberships', 'user_id', $user->id)
            ->withCount(['members', 'projects'])
            ->with(['memberships' => fn (HasMany $query) => $query->where('user_id', $user->id)])
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return WorkspaceResource::collection($workspaces);
    }

    /**
     * Create a workspace and register the creator as its first admin.
     */
    public function store(StoreWorkspaceRequest $request, CreateWorkspaceAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string, description?: string|null} $data */
        $data = $request->validated();

        $workspace = $action->execute($user, $data);

        $workspace->loadCount(['members', 'projects'])
            ->load(['memberships' => fn (HasMany $query) => $query->where('user_id', $user->id)]);

        return (new WorkspaceResource($workspace))->response()->setStatusCode(201);
    }

    /**
     * Show a workspace.
     */
    public function show(Request $request, Workspace $workspace): WorkspaceResource
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();

        $workspace->loadCount(['members', 'projects'])
            ->load(['memberships' => fn (HasMany $query) => $query->where('user_id', $user->id)]);

        return new WorkspaceResource($workspace);
    }

    /**
     * Update a workspace.
     */
    public function update(UpdateWorkspaceRequest $request, Workspace $workspace): WorkspaceResource
    {
        Gate::authorize('update', $workspace);

        $workspace->update($request->validated());

        $workspace->loadCount(['members', 'projects']);

        return new WorkspaceResource($workspace);
    }

    /**
     * Delete a workspace.
     */
    public function destroy(Workspace $workspace): Response
    {
        Gate::authorize('delete', $workspace);

        $workspace->delete();

        return response()->noContent();
    }
}
