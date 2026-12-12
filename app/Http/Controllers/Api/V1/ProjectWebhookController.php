<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\StoreProjectWebhookRequest;
use App\Http\Requests\Integrations\UpdateProjectWebhookRequest;
use App\Http\Resources\ProjectWebhookResource;
use App\Models\Project;
use App\Models\ProjectWebhook;
use App\Services\Integrations\WebhookDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectWebhookController extends Controller
{
    /**
     * List outbound webhooks configured on the project.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('update', $project);

        return ProjectWebhookResource::collection(
            $project->webhooks()->orderBy('id')->get(),
        );
    }

    /**
     * Create a project webhook subscription.
     */
    public function store(StoreProjectWebhookRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, url: string, secret?: string|null, events: list<string>, is_active?: bool} $data */
        $data = $request->validated();

        $webhook = $project->webhooks()->create([
            'name' => $data['name'],
            'url' => $data['url'],
            'secret' => $data['secret'] ?? null,
            'events' => $data['events'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return (new ProjectWebhookResource($webhook))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update a project webhook subscription.
     */
    public function update(
        UpdateProjectWebhookRequest $request,
        Project $project,
        ProjectWebhook $webhook,
    ): ProjectWebhookResource {
        abort_unless($webhook->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $webhook->update($request->validated());

        return new ProjectWebhookResource($webhook);
    }

    /**
     * Delete a project webhook subscription.
     */
    public function destroy(Project $project, ProjectWebhook $webhook): Response
    {
        abort_unless($webhook->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $webhook->delete();

        return response()->noContent();
    }

    /**
     * Send a signed test ping payload to the configured webhook URL.
     */
    public function test(
        Project $project,
        ProjectWebhook $webhook,
        WebhookDispatcher $dispatcher,
    ): JsonResponse {
        abort_unless($webhook->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $result = $dispatcher->send($webhook, $project, 'webhook.ping', [
            'message' => "Test delivery from {$project->key}",
        ]);

        return response()->json([
            'data' => new ProjectWebhookResource($webhook->refresh()),
            'meta' => $result,
        ]);
    }
}
