<?php

namespace App\Models;

use App\Enums\IssueLinkType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int $source_issue_id
 * @property int $target_issue_id
 * @property int|null $created_by
 * @property IssueLinkType $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read Issue $sourceIssue
 * @property-read Issue $targetIssue
 * @property-read User|null $creator
 */
#[Fillable([
    'project_id',
    'source_issue_id',
    'target_issue_id',
    'created_by',
    'type',
])]
class IssueLink extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => IssueLinkType::class,
        ];
    }

    /**
     * The project that owns both linked issues.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The source issue of the link.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function sourceIssue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'source_issue_id');
    }

    /**
     * The target issue of the link.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function targetIssue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'target_issue_id');
    }

    /**
     * The user who created the link.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
