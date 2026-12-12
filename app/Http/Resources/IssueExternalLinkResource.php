<?php

namespace App\Http\Resources;

use App\Models\IssueExternalLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin IssueExternalLink
 */
class IssueExternalLinkResource extends JsonResource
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
            'provider' => $this->provider,
            'kind' => $this->kind,
            'external_id' => $this->external_id,
            'title' => $this->title,
            'url' => $this->url,
            'status' => $this->status,
            'branch_name' => $this->branch_name,
            'author_name' => $this->author_name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
