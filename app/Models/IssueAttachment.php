<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $issue_id
 * @property int|null $user_id
 * @property int|null $comment_id
 * @property int|null $worklog_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int $size_bytes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Issue $issue
 * @property-read User|null $uploader
 * @property-read IssueComment|null $comment
 * @property-read IssueWorklog|null $worklog
 */
#[Fillable([
    'issue_id',
    'user_id',
    'comment_id',
    'worklog_id',
    'disk',
    'path',
    'original_name',
    'mime_type',
    'size_bytes',
])]
class IssueAttachment extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    /**
     * The issue the attachment belongs to.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * The user who uploaded the attachment.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Optional comment this attachment was uploaded with.
     *
     * @return BelongsTo<IssueComment, $this>
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(IssueComment::class, 'comment_id');
    }

    /**
     * Optional worklog this attachment was uploaded with.
     *
     * @return BelongsTo<IssueWorklog, $this>
     */
    public function worklog(): BelongsTo
    {
        return $this->belongsTo(IssueWorklog::class, 'worklog_id');
    }
}
