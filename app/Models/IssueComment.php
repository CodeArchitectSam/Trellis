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
 * @property int|null $user_id
 * @property int|null $parent_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Issue $issue
 * @property-read User|null $user
 * @property-read IssueComment|null $parent
 * @property-read Collection<int, IssueComment> $replies
 * @property-read Collection<int, IssueCommentReaction> $reactions
 * @property-read Collection<int, IssueAttachment> $attachments
 */
#[Fillable(['issue_id', 'user_id', 'parent_id', 'body'])]
class IssueComment extends Model
{
    /**
     * The issue this comment belongs to.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * The user that wrote the comment.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Parent comment when this entry is a threaded reply.
     *
     * @return BelongsTo<IssueComment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Threaded replies attached to this comment.
     *
     * @return HasMany<IssueComment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Emoji reactions on this comment.
     *
     * @return HasMany<IssueCommentReaction, $this>
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(IssueCommentReaction::class, 'comment_id');
    }

    /**
     * Attachments linked to this comment.
     *
     * @return HasMany<IssueAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(IssueAttachment::class, 'comment_id');
    }
}
