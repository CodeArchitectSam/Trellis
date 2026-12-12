<?php

namespace App\Http\Resources;

use App\Models\IssueWorklog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueWorklog
 */
class IssueWorklogResource extends JsonResource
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
            'issue_id' => $this->issue_id,
            'user_id' => $this->user_id,
            'minutes' => $this->minutes,
            'logged_at' => $this->logged_at->toDateString(),
            'description' => $this->description,
            'user' => $this->whenLoaded(
                'user',
                fn () => new UserResource($this->user),
            ),
            'attachments' => IssueAttachmentResource::collection($this->whenLoaded('attachments')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
