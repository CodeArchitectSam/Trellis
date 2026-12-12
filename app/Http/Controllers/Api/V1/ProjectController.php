<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Projects\CreateProjectAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectController extends Controller
{
    use ResolvesPagination;

    /**
     * List the projects in a workspace.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('view', $workspace);

        /** @var User $user */
        $user = $request->user();

        $projects = $workspace->projects()
            ->visibleTo($user)
            ->with([
                'workspace.memberships' => fn ($query) => $query->where('user_id', $user->id),
                'projectMemberships' => fn ($query) => $query->where('user_id', $user->id),
            ])
            ->withCount('workflowStatuses')
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return ProjectResource::collection($projects);
    }

    /**
     * Create a project and seed its default workflow statuses.
     */
    public function store(
        StoreProjectRequest $request,
        Workspace $workspace,
        CreateProjectAction $action,
    ): JsonResponse {
        Gate::authorize('createProject', $workspace);

        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string, key: string, description?: string|null} $data */
        $data = $request->validated();

        $project = $action->execute($workspace, $user, $data);

        $project->loadCount('workflowStatuses')->load('workflowStatuses');

        return (new ProjectResource($project))->response()->setStatusCode(201);
    }

    /**
     * Show a project with its workflow statuses.
     */
    public function show(Workspace $workspace, Project $project): ProjectResource
    {
        $this->ensureProjectBelongsToWorkspace($workspace, $project);
        Gate::authorize('view', $project);

        $project->loadCount('workflowStatuses')->load('workflowStatuses');

        return new ProjectResource($project);
    }

    /**
     * Show a project addressed by its own identifier, for SPA deep links.
     */
    public function showStandalone(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        $project->loadCount('workflowStatuses')->load('workflowStatuses');

        /** @var User|null $user */
        $user = $request->user();

        return response()->json([
            'data' => new ProjectResource($project),
            'meta' => [
                'can_manage' => Gate::allows('update', $project),
                'role' => $project->roleFor($user)?->value,
                'permissions' => [
                    'can_view' => Gate::allows('view', $project),
                    'can_manage' => Gate::allows('update', $project),
                    'can_create_issues' => Gate::allows('createIssue', $project),
                    'can_manage_statuses' => Gate::allows('manageStatuses', $project),
                    'can_manage_custom_fields' => Gate::allows('manageCustomFields', $project),
                    'can_manage_members' => Gate::allows('manageMembers', $project),
                ],
            ],
        ]);
    }

    /**
     * Update a project.
     */
    public function update(
        UpdateProjectRequest $request,
        Workspace $workspace,
        Project $project,
    ): ProjectResource {
        $this->ensureProjectBelongsToWorkspace($workspace, $project);
        Gate::authorize('update', $project);

        $project->update($request->validated());

        $project->loadCount('workflowStatuses');

        return new ProjectResource($project);
    }

    /**
     * Delete a project.
     */
    public function destroy(Workspace $workspace, Project $project): Response
    {
        $this->ensureProjectBelongsToWorkspace($workspace, $project);
        Gate::authorize('delete', $project);

        $project->delete();

        return response()->noContent();
    }

    /**
     * Ensure the bound project actually belongs to the routed workspace.
     */
    private function ensureProjectBelongsToWorkspace(Workspace $workspace, Project $project): void
    {
        abort_unless($project->workspace_id === $workspace->id, 404);
    }
}
