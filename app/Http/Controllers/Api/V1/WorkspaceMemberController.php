<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Api\V1\Concerns\ResolvesPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkspaceMembers\StoreWorkspaceMemberRequest;
use App\Http\Requests\WorkspaceMembers\UpdateWorkspaceMemberRequest;
use App\Http\Resources\WorkspaceMemberResource;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Workspaces\WorkspaceMemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkspaceMemberController extends Controller
{
    use ResolvesPagination;

    /**
     * List the members of a workspace.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('view', $workspace);

        $members = $workspace->memberships()
            ->with('user')
            ->orderBy('role')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return WorkspaceMemberResource::collection($members);
    }

    /**
     * Add a member to the workspace.
     */
    public function store(
        StoreWorkspaceMemberRequest $request,
        Workspace $workspace,
        WorkspaceMemberService $service,
    ): JsonResponse {
        Gate::authorize('manageMembers', $workspace);

        $user = User::query()
            ->where('email', $request->string('email')->toString())
            ->firstOrFail();

        $member = $service->add(
            $workspace,
            $user,
            WorkspaceRole::from($request->string('role')->toString()),
        );

        return (new WorkspaceMemberResource($member))->response()->setStatusCode(201);
    }

    /**
     * Change a member's role.
     */
    public function update(
        UpdateWorkspaceMemberRequest $request,
        Workspace $workspace,
        WorkspaceMember $member,
        WorkspaceMemberService $service,
    ): WorkspaceMemberResource {
        Gate::authorize('manageMembers', $workspace);
        $this->ensureMemberBelongsToWorkspace($workspace, $member);

        $member = $service->updateRole(
            $member,
            WorkspaceRole::from($request->string('role')->toString()),
        );

        return new WorkspaceMemberResource($member);
    }

    /**
     * Remove a member from the workspace.
     */
    public function destroy(
        Workspace $workspace,
        WorkspaceMember $member,
        WorkspaceMemberService $service,
    ): Response {
        Gate::authorize('manageMembers', $workspace);
        $this->ensureMemberBelongsToWorkspace($workspace, $member);

        $service->remove($member);

        return response()->noContent();
    }

    /**
     * Ensure the bound membership actually belongs to the routed workspace.
     */
    private function ensureMemberBelongsToWorkspace(Workspace $workspace, WorkspaceMember $member): void
    {
        abort_unless($member->workspace_id === $workspace->id, 404);
    }
}
