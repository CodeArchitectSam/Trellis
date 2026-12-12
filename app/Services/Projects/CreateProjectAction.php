<?php

namespace App\Services\Projects;

use App\Enums\ProjectRole;
use App\Enums\StatusCategory;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateProjectAction
{
    /**
     * The default software delivery pipeline seeded for every new project.
     *
     * @var list<array{name: string, category: StatusCategory, color: string}>
     */
    public const DEFAULT_WORKFLOW_STATUSES = [
        ['name' => 'Backlog', 'category' => StatusCategory::Todo, 'color' => '#6b7280'],
        ['name' => 'In Progress', 'category' => StatusCategory::InProgress, 'color' => '#3b82f6'],
        ['name' => 'Code Review', 'category' => StatusCategory::InProgress, 'color' => '#8b5cf6'],
        ['name' => 'QA', 'category' => StatusCategory::InProgress, 'color' => '#f59e0b'],
        ['name' => 'UAT', 'category' => StatusCategory::InProgress, 'color' => '#ec4899'],
        ['name' => 'Production', 'category' => StatusCategory::InProgress, 'color' => '#14b8a6'],
        ['name' => 'Done', 'category' => StatusCategory::Done, 'color' => '#22c55e'],
    ];

    /**
     * Create a project and seed its default workflow statuses.
     *
     * @param  array{name: string, key: string, description?: string|null, is_private?: bool}  $attributes
     */
    public function execute(Workspace $workspace, User $creator, array $attributes): Project
    {
        return DB::transaction(function () use ($workspace, $creator, $attributes): Project {
            $project = $workspace->projects()->create([
                'created_by' => $creator->id,
                'name' => $attributes['name'],
                'key' => Str::upper($attributes['key']),
                'description' => $attributes['description'] ?? null,
                'is_private' => (bool) ($attributes['is_private'] ?? false),
            ]);

            $project->projectMemberships()->create([
                'user_id' => $creator->id,
                'role' => ProjectRole::Admin,
            ]);

            $this->seedWorkflowStatuses($project);

            return $project;
        });
    }

    /**
     * Seed the seven default statuses, keeping positions 1 through 7.
     */
    private function seedWorkflowStatuses(Project $project): void
    {
        foreach (self::DEFAULT_WORKFLOW_STATUSES as $index => $status) {
            $project->workflowStatuses()->create([
                'name' => $status['name'],
                'slug' => Str::slug($status['name']),
                'category' => $status['category'],
                'color' => $status['color'],
                'position' => $index + 1,
            ]);
        }
    }
}
