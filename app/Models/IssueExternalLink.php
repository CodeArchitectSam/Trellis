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
 * @property string $provider
 * @property string $kind
 * @property string|null $external_id
 * @property string $title
 * @property string $url
 * @property string|null $status
 * @property string|null $branch_name
 * @property string|null $author_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Issue $issue
 * @property-read User|null $user
 */
#[Fillable([
    'issue_id',
    'user_id',
    'provider',
    'kind',
    'external_id',
    'title',
    'url',
    'status',
    'branch_name',
    'author_name',
])]
class IssueExternalLink extends Model
{
    /**
     * Supported Git providers.
     *
     * @var list<string>
     */
    public const PROVIDERS = ['github', 'gitlab'];

    /**
     * Supported external link kinds.
     *
     * @var list<string>
     */
    public const KINDS = ['pull_request', 'merge_request', 'commit', 'branch'];

    /**
     * Supported PR/MR statuses.
     *
     * @var list<string>
     */
    public const STATUSES = ['open', 'merged', 'closed'];

    /**
     * The issue linked to this PR, merge request, commit, or branch.
     *
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * The user who linked this external resource, if added manually.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
