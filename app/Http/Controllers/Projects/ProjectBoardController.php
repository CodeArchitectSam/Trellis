<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectBoardController extends Controller
{
    /**
     * Render the drag-and-drop project board for a project.
     */
    public function show(Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('Projects/ProjectBoardView', [
            'project' => [
                'id' => $project->id,
                'workspace_id' => $project->workspace_id,
                'name' => $project->name,
                'key' => $project->key,
                'description' => $project->description,
            ],
            'canManageWorkflow' => Gate::allows('manageStatuses', $project),
        ]);
    }
}
