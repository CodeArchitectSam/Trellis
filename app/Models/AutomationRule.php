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
 * @property string $trigger
 * @property bool $is_active
 * @property array<string, mixed>|null $conditions
 * @property array<string, mixed> $actions
 * @property int $executions_count
 * @property Carbon|null $last_executed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 */
#[Fillable(['project_id', 'name', 'trigger', 'is_active', 'conditions', 'actions', 'executions_count', 'last_executed_at'])]
class AutomationRule extends Model
{
    /**
     * Supported automation rule triggers.
     *
     * @var list<string>
     */
    public const TRIGGERS = [
        'subtask_status_changed',
        'issue_status_changed',
        'issue_created',
        'git_pr_merged',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'conditions' => 'array',
            'actions' => 'array',
            'executions_count' => 'integer',
            'last_executed_at' => 'datetime',
        ];
    }

    /**
     * Project that owns this automation rule.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
