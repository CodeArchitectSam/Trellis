<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\WorkflowStatuses\DestroyWorkflowStatusRequest;
use App\Http\Requests\WorkflowStatuses\ReorderWorkflowStatusesRequest;
use App\Http\Requests\WorkflowStatuses\StoreWorkflowStatusRequest;
use App\Http\Requests\WorkflowStatuses\UpdateWorkflowStatusRequest;
use App\Http\Resources\WorkflowStatusResource;
use App\Models\Project;
use App\Models\WorkflowStatus;
use App\Services\Projects\WorkflowStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkflowStatusController extends Controller
{
    /**
     * List the workflow statuses of a project in display order.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return WorkflowStatusResource::collection($project->workflowStatuses()->get());
    }

    /**
     * Create a workflow status.
     */
    public function store(
        StoreWorkflowStatusRequest $request,
        Project $project,
        WorkflowStatusService $service,
    ): JsonResponse {
        Gate::authorize('manageStatuses', $project);

        /** @var array{name: string, category: string, color?: string|null, position?: int|null, wip_limit?: int|null} $data */
        $data = $request->validated();

        $status = $service->create($project, $data);

        return (new WorkflowStatusResource($status))->response()->setStatusCode(201);
    }

    /**
     * Rename, recategorise, recolour or reposition a workflow status.
     */
    public function update(
        UpdateWorkflowStatusRequest $request,
        Project $project,
        WorkflowStatus $workflowStatus,
        WorkflowStatusService $service,
    ): WorkflowStatusResource {
        Gate::authorize('manageStatuses', $project);
        $this->ensureStatusBelongsToProject($project, $workflowStatus);

        /** @var array{name?: string, category?: string, color?: string|null, position?: int, wip_limit?: int|null} $data */
        $data = $request->validated();

        $status = $service->update($project, $workflowStatus, $data);

        return new WorkflowStatusResource($status);
    }

    /**
     * Persist a new ordering for the project's workflow statuses.
     */
    public function reorder(
        ReorderWorkflowStatusesRequest $request,
        Project $project,
        WorkflowStatusService $service,
    ): AnonymousResourceCollection {
        Gate::authorize('manageStatuses', $project);

        /** @var list<int> $statusIds */
        $statusIds = array_values(array_map('intval', $request->array('status_ids')));

        $statuses = $service->reorder($project, $statusIds);

        return WorkflowStatusResource::collection($statuses);
    }

    /**
     * Delete a workflow status, optionally migrating its issues to a target status.
     */
    public function destroy(
        DestroyWorkflowStatusRequest $request,
        Project $project,
        WorkflowStatus $workflowStatus,
        WorkflowStatusService $service,
    ): Response {
        Gate::authorize('manageStatuses', $project);
        $this->ensureStatusBelongsToProject($project, $workflowStatus);

        $targetStatusId = $request->input('target_status_id');

        $service->delete(
            $project,
            $workflowStatus,
            is_numeric($targetStatusId) ? (int) $targetStatusId : null,
        );

        return response()->noContent();
    }

    /**
     * Ensure the bound status actually belongs to the routed project.
     */
    private function ensureStatusBelongsToProject(Project $project, WorkflowStatus $status): void
    {
        abort_unless($status->project_id === $project->id, 404);
    }
}
