<?php

namespace App\Http\Resources;

use App\Models\IssueActivity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueActivity
 */
class IssueActivityResource extends JsonResource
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
            'field' => $this->field,
            'old_value' => $this->old_value,
            'new_value' => $this->new_value,
            'user' => $this->whenLoaded(
                'user',
                fn () => $this->user === null ? null : new UserResource($this->user),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
