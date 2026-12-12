<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomFields\StoreCustomFieldRequest;
use App\Http\Requests\CustomFields\UpdateCustomFieldRequest;
use App\Http\Resources\CustomFieldResource;
use App\Models\CustomField;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CustomFieldController extends Controller
{
    /**
     * List the custom fields configured for a project.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return CustomFieldResource::collection(
            $project->customFields()->orderBy('name')->get(),
        );
    }

    /**
     * Create a custom field for the project.
     */
    public function store(StoreCustomFieldRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('manageCustomFields', $project);

        $customField = $project->customFields()->create($request->validated());

        return (new CustomFieldResource($customField))->response()->setStatusCode(201);
    }

    /**
     * Show a custom field.
     */
    public function show(Project $project, CustomField $customField): CustomFieldResource
    {
        $this->ensureCustomFieldBelongsToProject($project, $customField);
        Gate::authorize('view', $project);

        return new CustomFieldResource($customField);
    }

    /**
     * Update a custom field.
     */
    public function update(
        UpdateCustomFieldRequest $request,
        Project $project,
        CustomField $customField,
    ): CustomFieldResource {
        $this->ensureCustomFieldBelongsToProject($project, $customField);
        Gate::authorize('manageCustomFields', $project);

        $customField->update($request->validated());

        return new CustomFieldResource($customField);
    }

    /**
     * Delete a custom field and its stored values.
     */
    public function destroy(Project $project, CustomField $customField): Response
    {
        $this->ensureCustomFieldBelongsToProject($project, $customField);
        Gate::authorize('manageCustomFields', $project);

        $customField->delete();

        return response()->noContent();
    }

    /**
     * Ensure the bound custom field actually belongs to the routed project.
     */
    private function ensureCustomFieldBelongsToProject(Project $project, CustomField $customField): void
    {
        abort_unless($customField->project_id === $project->id, 404);
    }
}
