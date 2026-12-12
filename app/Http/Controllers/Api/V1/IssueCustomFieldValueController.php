<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\IssueCustomFieldValues\UpsertIssueCustomFieldValueRequest;
use App\Http\Resources\IssueCustomFieldValueResource;
use App\Models\CustomField;
use App\Models\Issue;
use App\Models\Project;
use App\Services\Issues\IssueService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class IssueCustomFieldValueController extends Controller
{
    /**
     * List the custom field values stored on an issue.
     */
    public function index(Project $project, Issue $issue): AnonymousResourceCollection
    {
        $this->ensureIssueBelongsToProject($project, $issue);
        Gate::authorize('view', $issue);

        return IssueCustomFieldValueResource::collection(
            $issue->customFieldValues()->with('customField')->get(),
        );
    }

    /**
     * Create or replace a custom field value on an issue.
     */
    public function upsert(
        UpsertIssueCustomFieldValueRequest $request,
        Project $project,
        Issue $issue,
        CustomField $customField,
        IssueService $service,
    ): IssueCustomFieldValueResource|Response {
        $this->ensureIssueBelongsToProject($project, $issue);
        $this->ensureCustomFieldBelongsToProject($project, $customField);
        Gate::authorize('update', $issue);

        $value = $service->setCustomFieldValue($issue, $customField, $request->input('value'));

        if ($value === null) {
            return response()->noContent();
        }

        return new IssueCustomFieldValueResource($value);
    }

    /**
     * Clear a custom field value from an issue.
     */
    public function destroy(
        Project $project,
        Issue $issue,
        CustomField $customField,
        IssueService $service,
    ): Response {
        $this->ensureIssueBelongsToProject($project, $issue);
        $this->ensureCustomFieldBelongsToProject($project, $customField);
        Gate::authorize('update', $issue);

        $service->clearCustomFieldValue($issue, $customField);

        return response()->noContent();
    }

    /**
     * Ensure the bound issue actually belongs to the routed project.
     */
    private function ensureIssueBelongsToProject(Project $project, Issue $issue): void
    {
        abort_unless($issue->project_id === $project->id, 404);
    }

    /**
     * Ensure the bound custom field actually belongs to the routed project.
     */
    private function ensureCustomFieldBelongsToProject(Project $project, CustomField $customField): void
    {
        abort_unless($customField->project_id === $project->id, 404);
    }
}
