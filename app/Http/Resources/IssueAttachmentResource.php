<?php

namespace App\Http\Resources;

use App\Models\IssueAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueAttachment
 */
class IssueAttachmentResource extends JsonResource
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
            'comment_id' => $this->comment_id,
            'worklog_id' => $this->worklog_id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'uploader' => $this->whenLoaded(
                'uploader',
                fn () => $this->uploader === null ? null : new UserResource($this->uploader),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
