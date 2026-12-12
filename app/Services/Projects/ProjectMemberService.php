<?php

namespace App\Services\Projects;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ProjectMemberService
{
    /**
     * Assign or update an explicit project role for a workspace member.
     */
    public function upsert(Project $project, int $userId, ProjectRole $role): ProjectMember
    {
        /** @var User $target */
        $target = User::query()->findOrFail($userId);

        if ($project->workspace->isAdmin($target) && $role !== ProjectRole::Admin) {
            throw ValidationException::withMessages([
                'role' => 'Workspace administrators always retain Project Admin permissions.',
            ]);
        }

        /** @var ProjectMember $membership */
        $membership = $project->projectMemberships()->updateOrCreate(
            ['user_id' => $target->id],
            ['role' => $role],
        );

        return $membership->load('user');
    }

    /**
     * Update an existing project membership role.
     */
    public function updateRole(Project $project, ProjectMember $member, ProjectRole $role): ProjectMember
    {
        if ($project->workspace->isAdmin($member->user) && $role !== ProjectRole::Admin) {
            throw ValidationException::withMessages([
                'role' => 'Workspace administrators always retain Project Admin permissions.',
            ]);
        }

        $member->update(['role' => $role]);

        return $member->load('user');
    }

    /**
     * Remove an explicit project role assignment (reverting to workspace defaults or revoking private access).
     */
    public function remove(Project $project, ProjectMember $member, User $actor): void
    {
        if ($member->user_id === $actor->id && ! $project->workspace->isAdmin($actor)) {
            throw ValidationException::withMessages([
                'member' => 'You cannot remove your own project administrator access.',
            ]);
        }

        $member->delete();
    }
}
