<?php

namespace App\Models;

use App\Enums\ProjectRole;
use App\Enums\WorkspaceRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $workspace_id
 * @property int|null $created_by
 * @property string $name
 * @property string $key
 * @property string|null $description
 * @property bool $is_private
 * @property string|null $git_webhook_secret
 * @property int $issue_counter
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Workspace $workspace
 * @property-read User|null $creator
 * @property-read Collection<int, ProjectMember> $projectMemberships
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, WorkflowStatus> $workflowStatuses
 * @property-read Collection<int, Issue> $issues
 * @property-read Collection<int, CustomField> $customFields
 * @property-read Collection<int, Sprint> $sprints
 * @property-read Collection<int, Label> $labels
 * @property-read Collection<int, IssueLink> $issueLinks
 * @property-read Collection<int, AutomationRule> $automationRules
 * @property-read Collection<int, ProjectWebhook> $webhooks
 * @property-read int|null $workflow_statuses_count
 */
#[Fillable(['workspace_id', 'created_by', 'name', 'key', 'description', 'is_private', 'git_webhook_secret', 'issue_counter'])]
class Project extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'issue_counter' => 'integer',
        ];
    }

    /**
     * The workspace that owns the project.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * The user that created the project.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Explicit per-project role assignments overriding the workspace default.
     *
     * @return HasMany<ProjectMember, $this>
     */
    public function projectMemberships(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    /**
     * Users with explicit roles on this project.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Resolve the explicit project membership row for the given user, if any.
     */
    public function membershipFor(User $user): ?ProjectMember
    {
        if ($this->relationLoaded('projectMemberships')) {
            return $this->projectMemberships->firstWhere('user_id', $user->id);
        }

        return $this->projectMemberships()->where('user_id', $user->id)->first();
    }

    /**
     * Resolve the effective project role for a user, combining workspace and project rules.
     */
    public function roleFor(?User $user): ?ProjectRole
    {
        if ($user === null || ! $this->workspace->isMember($user)) {
            return null;
        }

        if ($this->workspace->isAdmin($user)) {
            return ProjectRole::Admin;
        }

        $membership = $this->membershipFor($user);

        if ($membership !== null) {
            return $membership->role;
        }

        return $this->is_private ? null : ProjectRole::Member;
    }

    /**
     * Determine whether the user can view this project.
     */
    public function canView(User $user): bool
    {
        return $this->roleFor($user) !== null;
    }

    /**
     * Determine whether the user can administer this project.
     */
    public function isAdmin(User $user): bool
    {
        return $this->roleFor($user) === ProjectRole::Admin;
    }

    /**
     * Determine whether the user can create or modify issues/comments/worklogs in this project.
     */
    public function canEditContent(User $user): bool
    {
        return in_array($this->roleFor($user), [ProjectRole::Admin, ProjectRole::Member], true);
    }

    /**
     * Scope projects visible to the given user across workspaces they belong to.
     *
     * @param  Builder<Project>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereHas('workspace.memberships', fn (Builder $q) => $q->where('user_id', $user->id))
            ->where(function (Builder $visibility) use ($user): void {
                $visibility
                    ->where('is_private', false)
                    ->orWhereHas('workspace.memberships', fn (Builder $q) => $q
                        ->where('user_id', $user->id)
                        ->where('role', WorkspaceRole::Admin->value))
                    ->orWhereHas('projectMemberships', fn (Builder $q) => $q->where('user_id', $user->id));
            });
    }

    /**
     * The workflow statuses configured for the project, in display order.
     *
     * @return HasMany<WorkflowStatus, $this>
     */
    public function workflowStatuses(): HasMany
    {
        return $this->hasMany(WorkflowStatus::class)->orderBy('position');
    }

    /**
     * The issues belonging to the project.
     *
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * The custom field definitions configured for the project.
     *
     * @return HasMany<CustomField, $this>
     */
    public function customFields(): HasMany
    {
        return $this->hasMany(CustomField::class);
    }

    /**
     * The sprints planned for the project.
     *
     * @return HasMany<Sprint, $this>
     */
    public function sprints(): HasMany
    {
        return $this->hasMany(Sprint::class);
    }

    /**
     * The labels configured for the project.
     *
     * @return HasMany<Label, $this>
     */
    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    /**
     * Workflow automation rules configured for this project.
     *
     * @return HasMany<AutomationRule, $this>
     */
    public function automationRules(): HasMany
    {
        return $this->hasMany(AutomationRule::class);
    }

    /**
     * Outbound webhooks configured for this project.
     *
     * @return HasMany<ProjectWebhook, $this>
     */
    public function webhooks(): HasMany
    {
        return $this->hasMany(ProjectWebhook::class);
    }

    /**
     * Links between issues in the project.
     *
     * @return HasMany<IssueLink, $this>
     */
    public function issueLinks(): HasMany
    {
        return $this->hasMany(IssueLink::class);
    }
}
