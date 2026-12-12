<?php

namespace App\Http\Resources;

use App\Models\IssueComment;
use App\Models\IssueCommentReaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueComment
 */
class IssueCommentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewerId = $request->user()?->id;

        return [
            'id' => $this->id,
            'issue_id' => $this->issue_id,
            'parent_id' => $this->parent_id,
            'body' => $this->body,
            'user' => $this->whenLoaded(
                'user',
                fn () => $this->user === null ? null : new UserResource($this->user),
            ),
            'reactions' => $this->whenLoaded('reactions', fn (): array => $this->reactions
                ->groupBy('emoji')
                ->map(fn ($group, string $emoji): array => [
                    'emoji' => $emoji,
                    'count' => $group->count(),
                    'reacted' => $viewerId !== null && $group->contains('user_id', $viewerId),
                    'users' => $group
                        ->map(fn (IssueCommentReaction $reaction): ?string => $reaction->relationLoaded('user') ? $reaction->user->name : null)
                        ->filter()
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all()),
            'attachments' => IssueAttachmentResource::collection($this->whenLoaded('attachments')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
