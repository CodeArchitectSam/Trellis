<?php

namespace App\Services\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use Illuminate\Validation\ValidationException;

class WorkspaceMemberService
{
    /**
     * Add a user to the workspace with the given role.
     */
    public function add(Workspace $workspace, User $user, WorkspaceRole $role): WorkspaceMember
    {
        $alreadyMember = $workspace->memberships()
            ->where('user_id', $user->id)
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages([
                'email' => 'This user is already a member of the workspace.',
            ]);
        }

        $member = $workspace->memberships()->create([
            'user_id' => $user->id,
            'role' => $role,
        ]);

        return $member->load('user');
    }

    /**
     * Change the role of an existing workspace member.
     */
    public function updateRole(WorkspaceMember $member, WorkspaceRole $role): WorkspaceMember
    {
        $workspace = $member->workspace;

        if ($member->user_id === $workspace->owner_id && ! $role->isAdmin()) {
            throw ValidationException::withMessages([
                'role' => 'The workspace owner must remain an admin.',
            ]);
        }

        if ($member->role->isAdmin() && ! $role->isAdmin()) {
            $this->ensureNotLastAdmin($workspace, $member->id, 'role');
        }

        $member->update(['role' => $role]);

        return $member->refresh()->load('user');
    }

    /**
     * Remove a member from the workspace.
     */
    public function remove(WorkspaceMember $member): void
    {
        $workspace = $member->workspace;

        if ($member->user_id === $workspace->owner_id) {
            throw ValidationException::withMessages([
                'member' => 'The workspace owner cannot be removed.',
            ]);
        }

        if ($member->role->isAdmin()) {
            $this->ensureNotLastAdmin($workspace, $member->id, 'member');
        }

        $member->delete();
    }

    /**
     * Guard against workspaces being left without an administrator.
     */
    private function ensureNotLastAdmin(Workspace $workspace, int $excludingId, string $errorKey): void
    {
        $remainingAdmins = $workspace->memberships()
            ->where('role', WorkspaceRole::Admin->value)
            ->whereKeyNot($excludingId)
            ->count();

        if ($remainingAdmins === 0) {
            throw ValidationException::withMessages([
                $errorKey => 'A workspace must keep at least one admin.',
            ]);
        }
    }
}
