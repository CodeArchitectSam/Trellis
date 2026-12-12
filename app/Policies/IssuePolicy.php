<?php

namespace App\Policies;

use App\Models\Issue;
use App\Models\User;

class IssuePolicy
{
    /**
     * Determine whether the user can view the issue.
     */
    public function view(User $user, Issue $issue): bool
    {
        return $issue->project->canView($user);
    }

    /**
     * Determine whether the user can update the issue.
     */
    public function update(User $user, Issue $issue): bool
    {
        return $issue->project->canEditContent($user);
    }

    /**
     * Determine whether the user can delete the issue.
     */
    public function delete(User $user, Issue $issue): bool
    {
        return $issue->project->isAdmin($user);
    }
}
