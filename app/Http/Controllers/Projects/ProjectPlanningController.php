<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectPlanningController extends Controller
{
    /**
     * Render the sprint planning view for a project.
     */
    public function backlog(Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('Projects/BacklogView', $this->pageProps($project));
    }

    /**
     * Render the epic rollup view for a project.
     */
    public function epics(Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('Projects/EpicsView', $this->pageProps($project));
    }

    /**
     * The shared payload used by both planning pages.
     *
     * @return array<string, mixed>
     */
    private function pageProps(Project $project): array
    {
        return [
            'project' => [
                'id' => $project->id,
                'workspace_id' => $project->workspace_id,
                'name' => $project->name,
                'key' => $project->key,
                'description' => $project->description,
            ],
            'canManageSprints' => Gate::allows('update', $project),
        ];
    }
}
