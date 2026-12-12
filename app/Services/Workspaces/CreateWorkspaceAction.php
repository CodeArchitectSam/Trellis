<?php

namespace App\Services\Workspaces;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateWorkspaceAction
{
    /**
     * Create a workspace and register the creator as its first admin.
     *
     * @param  array{name: string, description?: string|null}  $attributes
     */
    public function execute(User $owner, array $attributes): Workspace
    {
        return DB::transaction(function () use ($owner, $attributes): Workspace {
            $workspace = Workspace::query()->create([
                'owner_id' => $owner->id,
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug($attributes['name']),
                'description' => $attributes['description'] ?? null,
            ]);

            $workspace->memberships()->create([
                'user_id' => $owner->id,
                'role' => WorkspaceRole::Admin,
            ]);

            return $workspace;
        });
    }

    /**
     * Generate a workspace slug that is unique across the application.
     */
    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'workspace';
        $slug = $base;
        $suffix = 2;

        while (Workspace::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
