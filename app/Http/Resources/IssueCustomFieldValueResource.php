<?php

namespace App\Http\Resources;

use App\Models\IssueCustomFieldValue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueCustomFieldValue
 */
class IssueCustomFieldValueResource extends JsonResource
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
            'custom_field_id' => $this->custom_field_id,
            'value' => $this->typedValue(),
            'custom_field' => $this->whenLoaded('customField', fn () => new CustomFieldResource($this->customField)),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
