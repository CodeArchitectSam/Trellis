<?php

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function boardTestWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function boardTestProject(Workspace $workspace, User $creator): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => 'E-commerce',
        'key' => 'ECOM',
    ]);
}

it('serves the SPA shell for the project board', function () {
    $owner = User::factory()->create();
    $workspace = boardTestWorkspace($owner);
    $project = boardTestProject($workspace, $owner);

    $this->get("/projects/{$project->id}/board")
        ->assertOk()
        ->assertViewIs('spa');
});

it('keeps the project API protected for users outside the workspace', function () {
    $owner = User::factory()->create();
    $workspace = boardTestWorkspace($owner);
    $project = boardTestProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    $this->actingAs($member)
        ->getJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('meta.can_manage', false);

    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->getJson("/api/v1/projects/{$project->id}")
        ->assertForbidden();
});
