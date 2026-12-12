<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $owner_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $owner
 * @property-read Collection<int, WorkspaceMember> $memberships
 * @property-read Collection<int, WorkspaceInvitation> $invitations
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Project> $projects
 * @property-read int|null $members_count
 * @property-read int|null $projects_count
 */
#[Fillable(['owner_id', 'name', 'slug', 'description'])]
class Workspace extends Model
{
    /**
     * The user that owns the workspace.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * The membership rows for the workspace.
     *
     * @return HasMany<WorkspaceMember, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    /**
     * The pending and accepted invitations for the workspace.
     *
     * @return HasMany<WorkspaceInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    /**
     * The users that belong to the workspace, with their role on the pivot.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * The projects that belong to the workspace.
     *
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Resolve the membership row for the given user, if any.
     */
    public function membershipFor(User $user): ?WorkspaceMember
    {
        if ($this->relationLoaded('memberships')) {
            return $this->memberships->firstWhere('user_id', $user->id);
        }

        return $this->memberships()->where('user_id', $user->id)->first();
    }

    /**
     * Resolve the role the given user holds in the workspace.
     */
    public function roleFor(?User $user): ?WorkspaceRole
    {
        if ($user === null) {
            return null;
        }

        return $this->membershipFor($user)?->role;
    }

    /**
     * Determine whether the given user is a member of the workspace.
     */
    public function isMember(User $user): bool
    {
        return $this->membershipFor($user) !== null;
    }

    /**
     * Determine whether the given user can administer the workspace.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleFor($user) === WorkspaceRole::Admin;
    }
}
