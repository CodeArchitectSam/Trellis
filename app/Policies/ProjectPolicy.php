<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    /**
     * Determine whether the user can view the project.
     */
    public function view(User $user, Project $project): bool
    {
        return $project->canView($user);
    }

    /**
     * Determine whether the user can update the project.
     */
    public function update(User $user, Project $project): bool
    {
        return $project->isAdmin($user);
    }

    /**
     * Determine whether the user can delete the project.
     */
    public function delete(User $user, Project $project): bool
    {
        return $project->isAdmin($user);
    }

    /**
     * Determine whether the user can manage the project's workflow statuses.
     */
    public function manageStatuses(User $user, Project $project): bool
    {
        return $project->isAdmin($user);
    }

    /**
     * Determine whether the user can create issues in the project.
     */
    public function createIssue(User $user, Project $project): bool
    {
        return $project->canEditContent($user);
    }

    /**
     * Determine whether the user can manage the project's custom fields.
     */
    public function manageCustomFields(User $user, Project $project): bool
    {
        return $project->isAdmin($user);
    }

    /**
     * Determine whether the user can manage project-level members and roles.
     */
    public function manageMembers(User $user, Project $project): bool
    {
        return $project->isAdmin($user);
    }
}
