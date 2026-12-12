<?php

namespace App\Http\Resources;

use App\Models\Issue;
use App\Models\IssueLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Issue
 */
class IssueResource extends JsonResource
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
            'key' => $this->project->key.'-'.$this->issue_number,
            'project_id' => $this->project_id,
            'sprint_id' => $this->sprint_id,
            'parent_id' => $this->parent_id,
            'status_id' => $this->status_id,
            'issue_number' => $this->issue_number,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'priority' => $this->priority->value,
            'story_points' => $this->story_points,
            'start_date' => $this->start_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'original_estimate_minutes' => $this->original_estimate_minutes,
            'remaining_estimate_minutes' => $this->remaining_estimate_minutes,
            'logged_minutes' => (int) ($this->worklogs_sum_minutes ?? $this->worklogs()->sum('minutes')),
            'assignee_id' => $this->assignee_id,
            'reporter_id' => $this->reporter_id,
            'position' => $this->position,
            'subtasks_count' => $this->subtasks_count ?? $this->subtasks()->count(),
            'completed_subtasks_count' => $this->completed_subtasks_count ?? $this->completedSubtasksCount(),
            'external_links_count' => $this->whenCounted('external_links_count'),
            'watchers_count' => $this->watchers_count ?? $this->watchers()->count(),
            'is_watching' => $request->user() !== null
                ? ($this->relationLoaded('watchers')
                    ? $this->watchers->contains('id', $request->user()->id)
                    : $this->watchers()->whereKey($request->user()->id)->exists())
                : false,
            'watchers' => UserResource::collection($this->whenLoaded('watchers')),
            'status' => $this->whenLoaded('status', fn () => new WorkflowStatusResource($this->status)),
            'sprint' => $this->whenLoaded(
                'sprint',
                fn () => $this->sprint === null ? null : new SprintResource($this->sprint),
            ),
            'parent' => $this->whenLoaded(
                'parent',
                fn () => $this->parent === null ? null : new IssueResource($this->parent),
            ),
            'assignee' => $this->whenLoaded(
                'assignee',
                fn () => $this->assignee === null ? null : new UserResource($this->assignee),
            ),
            'reporter' => $this->whenLoaded(
                'reporter',
                fn () => $this->reporter === null ? null : new UserResource($this->reporter),
            ),
            'labels' => LabelResource::collection($this->whenLoaded('labels')),
            'attachments' => IssueAttachmentResource::collection($this->whenLoaded('attachments')),
            'links' => $this->when(
                $this->relationLoaded('outgoingLinks') && $this->relationLoaded('incomingLinks'),
                fn () => $this->formatLinks(),
            ),
            'custom_field_values' => IssueCustomFieldValueResource::collection(
                $this->whenLoaded('customFieldValues'),
            ),
            'subtasks' => IssueResource::collection($this->whenLoaded('subtasks')),
            'comments' => IssueCommentResource::collection($this->whenLoaded('comments')),
            'activities' => IssueActivityResource::collection($this->whenLoaded('activities')),
            'worklogs' => IssueWorklogResource::collection($this->whenLoaded('worklogs')),
            'external_links' => IssueExternalLinkResource::collection($this->whenLoaded('externalLinks')),
            'custom_fields' => $this->when(
                $this->relationLoaded('project') && $this->project->relationLoaded('customFields'),
                fn () => CustomFieldResource::collection($this->project->customFields),
            ),
            'project_labels' => $this->when(
                $this->relationLoaded('project') && $this->project->relationLoaded('labels'),
                fn () => LabelResource::collection($this->project->labels),
            ),
            'sprints' => $this->when(
                $this->relationLoaded('project') && $this->project->relationLoaded('sprints'),
                fn () => SprintResource::collection($this->project->sprints),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Format outgoing and incoming links from this issue's perspective.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function formatLinks(): Collection
    {
        $outgoing = $this->outgoingLinks->map(fn (IssueLink $link): array => [
            'id' => $link->id,
            'type' => $link->type->value,
            'issue' => $this->linkedIssueSummary($link->targetIssue),
        ]);

        $incoming = $this->incomingLinks->map(fn (IssueLink $link): array => [
            'id' => $link->id,
            'type' => $link->type->inverse()->value,
            'issue' => $this->linkedIssueSummary($link->sourceIssue),
        ]);

        return $outgoing->concat($incoming)->sortBy('id')->values();
    }

    /**
     * Build a compact summary for a linked issue.
     *
     * @return array<string, mixed>
     */
    private function linkedIssueSummary(Issue $linked): array
    {
        return [
            'id' => $linked->id,
            'key' => $linked->project->key.'-'.$linked->issue_number,
            'title' => $linked->title,
            'type' => $linked->type->value,
            'priority' => $linked->priority->value,
            'status_id' => $linked->status_id,
            'status' => $linked->relationLoaded('status')
                ? new WorkflowStatusResource($linked->status)
                : null,
        ];
    }
}
