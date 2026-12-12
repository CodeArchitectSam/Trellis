<?php

namespace App\Http\Resources;

use App\Models\ProjectWebhook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProjectWebhook
 */
class ProjectWebhookResource extends JsonResource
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
            'project_id' => $this->project_id,
            'name' => $this->name,
            'url' => $this->url,
            'has_secret' => $this->secret !== null && $this->secret !== '',
            'events' => $this->events,
            'is_active' => (bool) $this->is_active,
            'last_status_code' => $this->last_status_code,
            'last_triggered_at' => $this->last_triggered_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
