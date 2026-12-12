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

function planningTestWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function planningTestProject(Workspace $workspace, User $creator): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => 'E-commerce',
        'key' => 'ECOM',
    ]);
}

it('serves the SPA shell for every project planning route', function (string $section) {
    $owner = User::factory()->create();
    $workspace = planningTestWorkspace($owner);
    $project = planningTestProject($workspace, $owner);

    $this->get("/projects/{$project->id}/{$section}")
        ->assertOk()
        ->assertViewIs('spa');
})->with(['board', 'backlog', 'epics', 'settings']);

it('serves the SPA shell to guests so the client can redirect them', function () {
    $owner = User::factory()->create();
    $workspace = planningTestWorkspace($owner);
    $project = planningTestProject($workspace, $owner);

    $this->get("/projects/{$project->id}/backlog")
        ->assertOk()
        ->assertViewIs('spa');
});

it('protects sprint planning data from users outside the workspace', function () {
    $owner = User::factory()->create();
    $workspace = planningTestWorkspace($owner);
    $project = planningTestProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    $this->actingAs($member)
        ->getJson("/api/v1/projects/{$project->id}/sprints")
        ->assertOk();

    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->getJson("/api/v1/projects/{$project->id}/sprints")
        ->assertForbidden();
});
