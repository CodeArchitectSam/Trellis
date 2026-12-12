<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkspaceMembers\StoreWorkspaceInvitationRequest;
use App\Http\Resources\WorkspaceInvitationResource;
use App\Http\Resources\WorkspaceMemberResource;
use App\Mail\WorkspaceInvitationMail;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\Workspaces\WorkspaceMemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class WorkspaceInvitationController extends Controller
{
    /**
     * List pending invitations for the workspace.
     */
    public function index(Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('view', $workspace);

        $invitations = $workspace->invitations()
            ->whereNull('accepted_at')
            ->with('inviter')
            ->orderByDesc('created_at')
            ->get();

        return WorkspaceInvitationResource::collection($invitations);
    }

    /**
     * Add an existing user directly or create a pending workspace invitation.
     */
    public function store(
        StoreWorkspaceInvitationRequest $request,
        Workspace $workspace,
        WorkspaceMemberService $service,
    ): JsonResponse {
        Gate::authorize('manageMembers', $workspace);

        $email = $request->string('email')->toString();
        $role = WorkspaceRole::from($request->string('role')->toString());

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user !== null) {
            $member = $service->add($workspace, $user, $role);
            $workspace->invitations()->where('email', $email)->delete();

            return response()->json([
                'kind' => 'member',
                'data' => new WorkspaceMemberResource($member),
            ], 201);
        }

        /** @var WorkspaceInvitation $invitation */
        $invitation = $workspace->invitations()->updateOrCreate(
            ['email' => $email],
            [
                'invited_by' => $request->user()?->id,
                'role' => $role,
                'token' => Str::random(40),
                'accepted_at' => null,
            ],
        );

        $invitation->load(['workspace', 'inviter']);
        Mail::to($invitation->email)->send(new WorkspaceInvitationMail($invitation));

        return response()->json([
            'kind' => 'invitation',
            'data' => new WorkspaceInvitationResource($invitation),
        ], 201);
    }

    /**
     * Revoke a pending workspace invitation.
     */
    public function destroy(Workspace $workspace, WorkspaceInvitation $invitation): Response
    {
        Gate::authorize('manageMembers', $workspace);
        abort_unless($invitation->workspace_id === $workspace->id, 404);

        $invitation->delete();

        return response()->noContent();
    }
}
