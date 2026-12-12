<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property string $url
 * @property string|null $secret
 * @property list<string> $events
 * @property bool $is_active
 * @property int|null $last_status_code
 * @property Carbon|null $last_triggered_at
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 */
#[Fillable([
    'project_id',
    'name',
    'url',
    'secret',
    'events',
    'is_active',
    'last_status_code',
    'last_triggered_at',
    'last_error',
])]
class ProjectWebhook extends Model
{
    /**
     * Supported outbound webhook event names.
     *
     * @var list<string>
     */
    public const EVENTS = [
        'issue.created',
        'issue.updated',
        'issue.deleted',
        'comment.created',
        'git_link.created',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'events' => 'array',
            'is_active' => 'boolean',
            'last_status_code' => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    /**
     * Project that owns this webhook subscription.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
