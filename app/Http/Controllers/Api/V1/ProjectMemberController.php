<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProjectRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectMemberRequest;
use App\Http\Requests\Projects\UpdateProjectMemberRequest;
use App\Http\Resources\ProjectMemberResource;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Projects\ProjectMemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectMemberController extends Controller
{
    /**
     * List explicit project role assignments and current user's effective permissions.
     */
    public function index(Request $request, Project $project): JsonResponse
    {
        Gate::authorize('view', $project);

        /** @var User|null $actor */
        $actor = $request->user();

        $members = $project->projectMemberships()
            ->with('user')
            ->get()
            ->sortBy(fn (ProjectMember $member): string => strtolower($member->user->name))
            ->values();

        return response()->json([
            'data' => ProjectMemberResource::collection($members),
            'meta' => [
                'is_private' => (bool) $project->is_private,
                'effective_role' => $project->roleFor($actor)?->value,
                'permissions' => [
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
     * Assign or update a workspace member's role in the project.
     */
    public function store(
        StoreProjectMemberRequest $request,
        Project $project,
        ProjectMemberService $service,
    ): JsonResponse {
        Gate::authorize('manageMembers', $project);

        /** @var array{user_id: int, role: string} $data */
        $data = $request->validated();
        $membership = $service->upsert($project, (int) $data['user_id'], ProjectRole::from($data['role']));

        return (new ProjectMemberResource($membership))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Change a project member's role.
     */
    public function update(
        UpdateProjectMemberRequest $request,
        Project $project,
        ProjectMember $member,
        ProjectMemberService $service,
    ): ProjectMemberResource {
        abort_unless($member->project_id === $project->id, 404);
        Gate::authorize('manageMembers', $project);

        /** @var array{role: string} $data */
        $data = $request->validated();
        $updated = $service->updateRole($project, $member, ProjectRole::from($data['role']));

        return new ProjectMemberResource($updated);
    }

    /**
     * Remove an explicit project role assignment.
     */
    public function destroy(
        Request $request,
        Project $project,
        ProjectMember $member,
        ProjectMemberService $service,
    ): Response {
        abort_unless($member->project_id === $project->id, 404);
        Gate::authorize('manageMembers', $project);

        /** @var User $actor */
        $actor = $request->user();
        $service->remove($project, $member, $actor);

        return response()->noContent();
    }
}
