<?php

namespace App\Services\Search;

use App\Enums\StatusCategory;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class GlobalSearchService
{
    /**
     * Search projects and issues across workspaces accessible to the user.
     *
     * @return array{projects: Collection<int, Project>, issues: Collection<int, Issue>}
     */
    public function search(
        User $user,
        string $term,
        ?Workspace $workspace = null,
        int $limit = 12,
    ): array {
        $trimmed = trim($term);

        if ($trimmed === '') {
            return [
                'projects' => collect(),
                'issues' => collect(),
            ];
        }

        $workspaceIds = $workspace !== null
            ? [$workspace->id]
            : Workspace::query()
                ->whereHas('memberships', fn (Builder $q) => $q->where('user_id', $user->id))
                ->pluck('id')
                ->all();

        if ($workspaceIds === []) {
            return [
                'projects' => collect(),
                'issues' => collect(),
            ];
        }

        $projects = Project::query()
            ->visibleTo($user)
            ->whereIn('workspace_id', $workspaceIds)
            ->where(function (Builder $q) use ($trimmed): void {
                $q->where('name', 'like', "%{$trimmed}%")
                    ->orWhere('key', 'like', "%{$trimmed}%")
                    ->orWhere('description', 'like', "%{$trimmed}%");
            })
            ->orderBy('name')
            ->limit(min($limit, 10))
            ->get();

        $issues = Issue::query()
            ->whereHas('project', fn (Builder $project) => $project
                ->visibleTo($user)
                ->whereIn('workspace_id', $workspaceIds))
            ->with(['project', 'status', 'sprint', 'assignee', 'labels'])
            ->withCount([
                'subtasks',
                'watchers',
                'subtasks as completed_subtasks_count' => fn (Builder $q) => $q->whereHas(
                    'status',
                    fn (Builder $s) => $s->where('category', StatusCategory::Done->value),
                ),
            ])
            ->withSum('worklogs', 'minutes')
            ->search($trimmed)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return [
            'projects' => $projects,
            'issues' => $issues,
        ];
    }
}
