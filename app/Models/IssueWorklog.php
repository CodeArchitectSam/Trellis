<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $issue_id
 * @property int $user_id
 * @property int $minutes
 * @property Carbon $logged_at
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Issue $issue
 * @property-read User $user
 * @property-read Collection<int, IssueAttachment> $attachments
 */
#[Fillable(['issue_id', 'user_id', 'minutes', 'logged_at', 'description'])]
class IssueWorklog extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minutes' => 'integer',
            'logged_at' => 'date',
        ];
    }

    /**
     * Issue that this worklog belongs to.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * User who logged the work.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Attachments linked to this worklog entry.
     *
     * @return HasMany<IssueAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(IssueAttachment::class, 'worklog_id');
    }
}
