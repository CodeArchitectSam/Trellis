<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Labels\StoreLabelRequest;
use App\Http\Requests\Labels\UpdateLabelRequest;
use App\Http\Resources\LabelResource;
use App\Models\Label;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class LabelController extends Controller
{
    /**
     * List all labels configured for the project.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return LabelResource::collection($project->labels()->get());
    }

    /**
     * Create a new label in the project.
     */
    public function store(StoreLabelRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('createIssue', $project);

        /** @var array{name: string, color?: string|null} $data */
        $data = $request->validated();

        $label = $project->labels()->create([
            'name' => $data['name'],
            'color' => $data['color'] ?? '#6366f1',
        ]);

        return (new LabelResource($label))->response()->setStatusCode(201);
    }

    /**
     * Rename or recolor a project label.
     */
    public function update(UpdateLabelRequest $request, Project $project, Label $label): LabelResource
    {
        abort_unless($label->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $label->update($request->validated());

        return new LabelResource($label);
    }

    /**
     * Delete a label and detach it from all issues.
     */
    public function destroy(Project $project, Label $label): Response
    {
        abort_unless($label->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $label->delete();

        return response()->noContent();
    }
}
