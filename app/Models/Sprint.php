<?php

namespace App\Models;

use App\Enums\SprintStatus;
use App\Enums\StatusCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $project_id
 * @property string $name
 * @property SprintStatus $status
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Project $project
 * @property-read Collection<int, Issue> $issues
 * @property-read int|null $issues_count
 * @property-read int|null $completed_issues_count
 */
#[Fillable([
    'project_id',
    'name',
    'status',
    'starts_at',
    'ends_at',
    'started_at',
    'completed_at',
])]
class Sprint extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SprintStatus::class,
            'starts_at' => 'date',
            'ends_at' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * The project this sprint belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * The issues planned into the sprint.
     *
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * Limit the query to the project's active sprint.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Active->value);
    }

    /**
     * Limit the query to the project's planned sprints.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopePlanned(Builder $query): Builder
    {
        return $query->where('status', SprintStatus::Planned->value);
    }

    /**
     * Add the total and done-category issue counts to the query.
     *
     * @param  Builder<Sprint>  $query
     * @return Builder<Sprint>
     */
    public function scopeWithIssueCounts(Builder $query): Builder
    {
        return $query->withCount([
            'issues as issues_count',
            'issues as completed_issues_count' => fn ($query) => $query->whereHas(
                'status',
                fn ($query) => $query->where('category', StatusCategory::Done->value),
            ),
        ]);
    }

    /**
     * Determine whether this sprint can be started.
     */
    public function isPlanned(): bool
    {
        return $this->status === SprintStatus::Planned;
    }

    /**
     * Determine whether this sprint is currently running.
     */
    public function isActive(): bool
    {
        return $this->status === SprintStatus::Active;
    }
}
