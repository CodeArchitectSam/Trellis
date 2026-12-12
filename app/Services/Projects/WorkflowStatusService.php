<?php

namespace App\Services\Projects;

use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\WorkflowStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkflowStatusService
{
    /**
     * Create a workflow status, inserting it at the requested position.
     *
     * @param  array{name: string, category: StatusCategory|string, color?: string|null, position?: int|null, wip_limit?: int|null}  $attributes
     */
    public function create(Project $project, array $attributes): WorkflowStatus
    {
        return DB::transaction(function () use ($project, $attributes): WorkflowStatus {
            $count = $project->workflowStatuses()->count();
            $position = $attributes['position'] ?? ($count + 1);
            $position = max(1, min((int) $position, $count + 1));

            if ($position <= $count) {
                $project->workflowStatuses()
                    ->where('position', '>=', $position)
                    ->increment('position');
            }

            return $project->workflowStatuses()->create([
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug($project, $attributes['name']),
                'category' => $attributes['category'],
                'color' => $attributes['color'] ?? '#6b7280',
                'position' => $position,
                'wip_limit' => $attributes['wip_limit'] ?? null,
            ]);
        });
    }

    /**
     * Rename, recategorise, recolour or reposition a workflow status.
     *
     * @param  array{name?: string, category?: StatusCategory|string, color?: string|null, position?: int, wip_limit?: int|null}  $attributes
     */
    public function update(Project $project, WorkflowStatus $status, array $attributes): WorkflowStatus
    {
        return DB::transaction(function () use ($project, $status, $attributes): WorkflowStatus {
            if (array_key_exists('name', $attributes) && $attributes['name'] !== $status->name) {
                $status->name = $attributes['name'];
                $status->slug = $this->uniqueSlug($project, $status->name, $status->id);
            }

            if (array_key_exists('category', $attributes)) {
                $status->category = $attributes['category'] instanceof StatusCategory
                    ? $attributes['category']
                    : StatusCategory::from($attributes['category']);
            }

            if (array_key_exists('color', $attributes) && $attributes['color'] !== null) {
                $status->color = $attributes['color'];
            }

            if (array_key_exists('wip_limit', $attributes)) {
                $status->wip_limit = $attributes['wip_limit'];
            }

            $status->save();

            if (array_key_exists('position', $attributes) && $attributes['position'] !== $status->position) {
                $this->moveToPosition($project, $status, $attributes['position']);
            }

            return $status->refresh();
        });
    }

    /**
     * Persist a complete new ordering for the project's statuses.
     *
     * @param  list<int>  $statusIds
     * @return Collection<int, WorkflowStatus>
     */
    public function reorder(Project $project, array $statusIds): Collection
    {
        $existingIds = $project->workflowStatuses()->pluck('id')->all();

        $sortedExisting = $existingIds;
        $sortedGiven = $statusIds;
        sort($sortedExisting);
        sort($sortedGiven);

        if ($sortedExisting !== $sortedGiven) {
            throw ValidationException::withMessages([
                'status_ids' => 'The provided ordering must contain every workflow status in the project exactly once.',
            ]);
        }

        return DB::transaction(function () use ($project, $statusIds): Collection {
            $this->applyPositions($statusIds);

            return $project->workflowStatuses()->get();
        });
    }

    /**
     * Delete a workflow status, optionally migrating its issues to a target status.
     */
    public function delete(Project $project, WorkflowStatus $status, ?int $targetStatusId = null): void
    {
        DB::transaction(function () use ($project, $status, $targetStatusId): void {
            $issueCount = $this->issueCountFor($status);

            if ($issueCount > 0) {
                if ($targetStatusId === null) {
                    throw ValidationException::withMessages([
                        'target_status_id' => "This status still holds {$issueCount} issue(s). Provide a target_status_id to migrate them before deleting.",
                    ]);
                }

                $target = $project->workflowStatuses()->whereKey($targetStatusId)->first();

                if ($target === null || $target->is($status)) {
                    throw ValidationException::withMessages([
                        'target_status_id' => 'The target status must belong to the same project and differ from the status being deleted.',
                    ]);
                }

                $this->migrateIssues($status, $target);
            }

            $position = $status->position;
            $status->delete();

            $project->workflowStatuses()
                ->where('position', '>', $position)
                ->decrement('position');
        });
    }

    /**
     * Move a single status to the requested one-based position.
     */
    private function moveToPosition(Project $project, WorkflowStatus $status, int $position): void
    {
        /** @var list<int> $orderedIds */
        $orderedIds = $project->workflowStatuses()
            ->whereKeyNot($status->id)
            ->orderBy('position')
            ->pluck('id')
            ->all();

        $index = max(1, min($position, count($orderedIds) + 1)) - 1;

        array_splice($orderedIds, $index, 0, [$status->id]);

        $this->applyPositions($orderedIds);
    }

    /**
     * Write sequential one-based positions for the given status ids.
     *
     * @param  list<int>  $orderedIds
     */
    private function applyPositions(array $orderedIds): void
    {
        foreach ($orderedIds as $index => $id) {
            WorkflowStatus::query()
                ->whereKey($id)
                ->update(['position' => $index + 1]);
        }
    }

    /**
     * Count the issues currently assigned to the status.
     */
    private function issueCountFor(WorkflowStatus $status): int
    {
        if (! Schema::hasTable('issues')) {
            return 0;
        }

        return (int) DB::table('issues')->where('status_id', $status->id)->count();
    }

    /**
     * Move every issue from one status to another.
     */
    private function migrateIssues(WorkflowStatus $from, WorkflowStatus $to): void
    {
        DB::table('issues')
            ->where('status_id', $from->id)
            ->update(['status_id' => $to->id]);
    }

    /**
     * Build a slug that is unique within the project.
     */
    private function uniqueSlug(Project $project, string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'status';
        $slug = $base;
        $suffix = 2;

        while ($this->slugExists($project, $slug, $ignoreId)) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /**
     * Determine whether a slug is already used by another status in the project.
     */
    private function slugExists(Project $project, string $slug, ?int $ignoreId): bool
    {
        return $project->workflowStatuses()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }
}
