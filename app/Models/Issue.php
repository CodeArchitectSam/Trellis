<?php

namespace App\Models;

use App\Enums\IssuePriority;
use App\Enums\IssueType;
use App\Enums\StatusCategory;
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
 * @property int $project_id
 * @property int|null $sprint_id
 * @property int|null $parent_id
 * @property int $status_id
 * @property int $issue_number
 * @property string $title
 * @property string|null $description
 * @property IssueType $type
 * @property IssuePriority $priority
 * @property float|null $story_points
 * @property Carbon|null $start_date
 * @property Carbon|null $due_date
 * @property int|null $original_estimate_minutes
 * @property int|null $remaining_estimate_minutes
 * @property int|null $assignee_id
 * @property int|null $reporter_id
 * @property float $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read WorkflowStatus $status
 * @property-read Sprint|null $sprint
 * @property-read Issue|null $parent
 * @property-read Collection<int, Issue> $children
 * @property-read Collection<int, Issue> $subtasks
 * @property-read Collection<int, IssueCustomFieldValue> $customFieldValues
 * @property-read Collection<int, IssueComment> $comments
 * @property-read Collection<int, IssueActivity> $activities
 * @property-read Collection<int, IssueWorklog> $worklogs
 * @property-read Collection<int, IssueExternalLink> $externalLinks
 * @property-read Collection<int, User> $watchers
 * @property-read Collection<int, Label> $labels
 * @property-read Collection<int, IssueAttachment> $attachments
 * @property-read Collection<int, IssueLink> $outgoingLinks
 * @property-read Collection<int, IssueLink> $incomingLinks
 * @property-read User|null $assignee
 * @property-read User|null $reporter
 * @property-read int|null $subtasks_count
 * @property-read int|null $completed_subtasks_count
 * @property-read int|null $watchers_count
 * @property-read int|string|null $worklogs_sum_minutes
 */
#[Fillable([
    'project_id',
    'sprint_id',
    'parent_id',
    'status_id',
    'issue_number',
    'title',
    'description',
    'type',
    'priority',
    'story_points',
    'start_date',
    'due_date',
    'original_estimate_minutes',
    'remaining_estimate_minutes',
    'assignee_id',
    'reporter_id',
    'position',
])]
class Issue extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => IssueType::class,
            'priority' => IssuePriority::class,
            'issue_number' => 'integer',
            'sprint_id' => 'integer',
            'story_points' => 'float',
            'start_date' => 'date',
            'due_date' => 'date',
            'original_estimate_minutes' => 'integer',
            'remaining_estimate_minutes' => 'integer',
            'position' => 'float',
        ];
    }

    /**
     * The project that owns the issue.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The workflow status the issue currently sits in.
     *
     * @return BelongsTo<WorkflowStatus, $this>
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(WorkflowStatus::class, 'status_id');
    }

    /**
     * The sprint the issue is planned into, if any.
     *
     * @return BelongsTo<Sprint, $this>
     */
    public function sprint(): BelongsTo
    {
        return $this->belongsTo(Sprint::class);
    }

    /**
     * The parent issue, if any.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Every direct child of the issue.
     *
     * @return HasMany<Issue, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The direct subtasks of the issue.
     *
     * @return HasMany<Issue, $this>
     */
    public function subtasks(): HasMany
    {
        return $this->children()->where('type', IssueType::Subtask->value);
    }

    /**
     * The user the issue is assigned to.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * The user that reported the issue.
     *
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * The custom field values attached to the issue.
     *
     * @return HasMany<IssueCustomFieldValue, $this>
     */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(IssueCustomFieldValue::class);
    }

    /**
     * The comments left on the issue.
     *
     * @return HasMany<IssueComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(IssueComment::class);
    }

    /**
     * The recorded field changes for the issue.
     *
     * @return HasMany<IssueActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(IssueActivity::class);
    }

    /**
     * Worklogs recorded against this issue.
     *
     * @return HasMany<IssueWorklog, $this>
     */
    public function worklogs(): HasMany
    {
        return $this->hasMany(IssueWorklog::class);
    }

    /**
     * Linked GitHub/GitLab pull requests, merge requests, commits, and branches.
     *
     * @return HasMany<IssueExternalLink, $this>
     */
    public function externalLinks(): HasMany
    {
        return $this->hasMany(IssueExternalLink::class);
    }

    /**
     * Users watching this issue for updates.
     *
     * @return BelongsToMany<User, $this>
     */
    public function watchers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'issue_watchers')->withTimestamps();
    }

    /**
     * Labels attached to this issue.
     *
     * @return BelongsToMany<Label, $this>
     */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'issue_label')->withTimestamps();
    }

    /**
     * Files attached to this issue.
     *
     * @return HasMany<IssueAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(IssueAttachment::class);
    }

    /**
     * Links where this issue is the source.
     *
     * @return HasMany<IssueLink, $this>
     */
    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(IssueLink::class, 'source_issue_id');
    }

    /**
     * Links where this issue is the target.
     *
     * @return HasMany<IssueLink, $this>
     */
    public function incomingLinks(): HasMany
    {
        return $this->hasMany(IssueLink::class, 'target_issue_id');
    }

    /**
     * Scope issues matching an issue key (e.g. ECOM-12), issue number, title, or description.
     *
     * @param  Builder<Issue>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $trimmed = trim($term);

        if ($trimmed === '') {
            return;
        }

        $keyPrefix = null;
        $issueNumber = null;
        $partialKeyPrefix = null;
        $numericIssueNumber = null;

        if (preg_match('/^([A-Za-z][A-Za-z0-9]*)-(\d+)$/', $trimmed, $matches) === 1) {
            $keyPrefix = strtoupper($matches[1]);
            $issueNumber = (int) $matches[2];
        } elseif (preg_match('/^#?(\d+)$/', $trimmed, $matches) === 1) {
            $numericIssueNumber = (int) $matches[1];
        } elseif (preg_match('/^([A-Za-z][A-Za-z0-9]*)-$/', $trimmed, $matches) === 1) {
            $partialKeyPrefix = strtoupper($matches[1]);
        }

        $query->where(function (Builder $nested) use (
            $trimmed,
            $keyPrefix,
            $issueNumber,
            $partialKeyPrefix,
            $numericIssueNumber,
        ): void {
            $nested
                ->where('title', 'like', "%{$trimmed}%")
                ->orWhere('description', 'like', "%{$trimmed}%");

            if ($keyPrefix !== null && $issueNumber !== null) {
                $nested->orWhere(function (Builder $keyQuery) use ($keyPrefix, $issueNumber): void {
                    $keyQuery
                        ->where('issue_number', $issueNumber)
                        ->whereHas('project', fn (Builder $project) => $project->where('key', $keyPrefix));
                });
            } elseif ($numericIssueNumber !== null) {
                $nested->orWhere('issue_number', $numericIssueNumber);
            } elseif ($partialKeyPrefix !== null) {
                $nested->orWhereHas('project', fn (Builder $project) => $project->where('key', $partialKeyPrefix));
            }
        });
    }

    /**
     * Count the subtasks whose status maps to the "done" category.
     */
    public function completedSubtasksCount(): int
    {
        return $this->subtasks()
            ->whereHas('status', fn ($query) => $query->where('category', StatusCategory::Done->value))
            ->count();
    }
}
