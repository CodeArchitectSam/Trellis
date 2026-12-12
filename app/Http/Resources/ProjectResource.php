<?php

namespace App\Http\Resources;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Project
 */
class ProjectResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'name' => $this->name,
            'key' => $this->key,
            'description' => $this->description,
            'is_private' => (bool) $this->is_private,
            'can_manage' => $request->user() !== null ? $this->isAdmin($request->user()) : false,
            'has_git_webhook_secret' => $this->git_webhook_secret !== null && $this->git_webhook_secret !== '',
            'issue_counter' => $this->issue_counter,
            'created_by' => $this->created_by,
            'workflow_statuses_count' => $this->whenCounted('workflow_statuses_count'),
            'workflow_statuses' => WorkflowStatusResource::collection($this->whenLoaded('workflowStatuses')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
