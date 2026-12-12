<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\StoreAutomationRuleRequest;
use App\Http\Requests\Automation\UpdateAutomationRuleRequest;
use App\Http\Resources\AutomationRuleResource;
use App\Models\AutomationRule;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AutomationRuleController extends Controller
{
    /**
     * List automation rules configured on the project.
     */
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        return AutomationRuleResource::collection(
            $project->automationRules()->orderBy('id')->get(),
        );
    }

    /**
     * Create a new workflow automation rule on the project.
     */
    public function store(StoreAutomationRuleRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        /** @var array{name: string, trigger: string, is_active?: bool, conditions?: array<string, mixed>|null, actions: array<string, mixed>} $data */
        $data = $request->validated();

        $rule = $project->automationRules()->create([
            'name' => $data['name'],
            'trigger' => $data['trigger'],
            'is_active' => $data['is_active'] ?? true,
            'conditions' => $data['conditions'] ?? null,
            'actions' => $data['actions'],
        ]);

        return (new AutomationRuleResource($rule))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Update an automation rule.
     */
    public function update(
        UpdateAutomationRuleRequest $request,
        Project $project,
        AutomationRule $automationRule,
    ): AutomationRuleResource {
        abort_unless($automationRule->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $automationRule->update($request->validated());

        return new AutomationRuleResource($automationRule);
    }

    /**
     * Delete an automation rule.
     */
    public function destroy(Project $project, AutomationRule $automationRule): Response
    {
        abort_unless($automationRule->project_id === $project->id, 404);
        Gate::authorize('update', $project);

        $automationRule->delete();

        return response()->noContent();
    }
}
