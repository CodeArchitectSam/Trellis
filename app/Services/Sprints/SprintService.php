<?php

namespace App\Services\Sprints;

use App\Enums\SprintStatus;
use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SprintService
{
    /**
     * Create a planned sprint for the project.
     *
     * @param  array{name: string, starts_at?: string|null, ends_at?: string|null}  $attributes
     */
    public function create(Project $project, array $attributes): Sprint
    {
        return $project->sprints()->create([
            'name' => $attributes['name'],
            'status' => SprintStatus::Planned,
            'starts_at' => $attributes['starts_at'] ?? null,
            'ends_at' => $attributes['ends_at'] ?? null,
        ]);
    }

    /**
     * Update the editable details of a sprint.
     *
     * @param  array{name?: string, starts_at?: string|null, ends_at?: string|null}  $attributes
     */
    public function update(Sprint $sprint, array $attributes): Sprint
    {
        $sprint->fill($attributes);
        $sprint->save();

        return $sprint;
    }

    /**
     * Start a planned sprint, ensuring the project only runs one at a time.
     */
    public function start(Sprint $sprint): Sprint
    {
        return DB::transaction(function () use ($sprint): Sprint {
            /** @var Sprint $locked */
            $locked = Sprint::query()
                ->whereKey($sprint->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPlanned()) {
                throw ValidationException::withMessages([
                    'sprint' => 'Only planned sprints can be started.',
                ]);
            }

            $alreadyActive = Sprint::query()
                ->where('project_id', $locked->project_id)
                ->where('status', SprintStatus::Active->value)
                ->whereKeyNot($locked->id)
                ->exists();

            if ($alreadyActive) {
                throw ValidationException::withMessages([
                    'sprint' => 'This project already has an active sprint. Complete it before starting another.',
                ]);
            }

            $locked->status = SprintStatus::Active;
            $locked->started_at = Carbon::now();
            $locked->completed_at = null;
            $locked->save();

            return $locked;
        });
    }

    /**
     * Complete an active sprint and relocate every issue that is not done.
     *
     * Issues in the "done" status category stay attached to the completed
     * sprint as a historical record. Everything else (including work stuck in
     * Code Review, QA, UAT or Production) is moved to the next planned sprint
     * or back to the backlog when the caller requests it.
     *
     * @return array{sprint: Sprint, moved_issues: int, target: Sprint|null}
     */
    public function complete(Sprint $sprint, string $moveIncompleteTo): array
    {
        return DB::transaction(function () use ($sprint, $moveIncompleteTo): array {
            /** @var Sprint $locked */
            $locked = Sprint::query()
                ->whereKey($sprint->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'sprint' => 'Only an active sprint can be completed.',
                ]);
            }

            $target = $moveIncompleteTo === 'next'
                ? Sprint::query()
                    ->where('project_id', $locked->project_id)
                    ->where('status', SprintStatus::Planned->value)
                    ->whereKeyNot($locked->id)
                    ->orderBy('starts_at')
                    ->orderBy('id')
                    ->first()
                : null;

            $incompleteIssues = $locked->issues()
                ->whereHas(
                    'status',
                    fn ($query) => $query->where('category', '!=', StatusCategory::Done->value),
                )
                ->get();

            foreach ($incompleteIssues as $issue) {
                $issue->sprint_id = $target?->id;
                $issue->save();
            }

            $locked->status = SprintStatus::Completed;
            $locked->completed_at = Carbon::now();
            $locked->save();

            return [
                'sprint' => $locked,
                'moved_issues' => $incompleteIssues->count(),
                'target' => $target,
            ];
        });
    }

    /**
     * Delete a planned or completed sprint and return any attached issues to the backlog.
     */
    public function delete(Sprint $sprint): void
    {
        DB::transaction(function () use ($sprint): void {
            /** @var Sprint $locked */
            $locked = Sprint::query()
                ->whereKey($sprint->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isActive()) {
                throw ValidationException::withMessages([
                    'sprint' => 'Active sprints cannot be deleted. Complete the sprint first.',
                ]);
            }

            foreach ($locked->issues()->get() as $issue) {
                $issue->sprint_id = null;
                $issue->save();
            }

            $locked->delete();
        });
    }
}
