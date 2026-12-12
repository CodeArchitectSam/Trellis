<?php

use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Issues\IssueService;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function moveTestWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function moveTestProject(Workspace $workspace, User $creator, string $key = 'ECOM'): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => "Project {$key}",
        'key' => $key,
    ]);
}

it('moves issues across columns and reorders them within a column', function () {
    $owner = User::factory()->create();
    $workspace = moveTestWorkspace($owner);
    $project = moveTestProject($workspace, $owner);
    $service = app(IssueService::class);

    $first = $service->create($project, $owner, ['title' => 'First task', 'type' => 'task']);
    $second = $service->create($project, $owner, ['title' => 'Second task', 'type' => 'task']);
    $third = $service->create($project, $owner, ['title' => 'Third task', 'type' => 'task']);

    $backlog = $project->workflowStatuses()->where('name', 'Backlog')->firstOrFail();
    $inProgress = $project->workflowStatuses()->where('name', 'In Progress')->firstOrFail();
    $done = $project->workflowStatuses()->where('name', 'Done')->firstOrFail();

    expect($first->status_id)->toBe($backlog->id);

    Sanctum::actingAs($owner);

    $this->patchJson("/api/v1/issues/{$second->id}/move", [
        'status_id' => $done->id,
        'position' => 1,
    ])->assertOk()
        ->assertJsonPath('data.id', $second->id)
        ->assertJsonPath('data.status_id', $done->id)
        ->assertJsonPath('data.assignee_id', null);

    $this->patchJson("/api/v1/issues/{$third->id}/move", [
        'status_id' => $done->id,
        'position' => 0.5,
    ])->assertOk()
        ->assertJsonPath('data.status_id', $done->id);

    expect((float) $third->refresh()->position)->toBe(0.5)
        ->and($third->status_id)->toBe($done->id);

    // Omitting the position appends the issue to the destination column.
    $this->patchJson("/api/v1/issues/{$first->id}/move", [
        'status_id' => $done->id,
    ])->assertOk()
        ->assertJsonPath('data.status_id', $done->id);

    expect((float) $first->refresh()->position)->toBe(2.0);

    // Moving back to another column keeps the requested position.
    $this->patchJson("/api/v1/issues/{$first->id}/move", [
        'status_id' => $inProgress->id,
        'position' => 1,
    ])->assertOk()
        ->assertJsonPath('data.status_id', $inProgress->id);

    expect($first->refresh()->status_id)->toBe($inProgress->id)
        ->and((float) $first->position)->toBe(1.0);
});

it('rejects moves to a status from another project', function () {
    $owner = User::factory()->create();
    $workspace = moveTestWorkspace($owner);
    $project = moveTestProject($workspace, $owner);
    $foreignProject = moveTestProject($workspace, $owner, 'OTHR');

    $issue = app(IssueService::class)->create($project, $owner, [
        'title' => 'Movable task',
        'type' => 'task',
    ]);

    $foreignStatus = $foreignProject->workflowStatuses()->firstOrFail();

    Sanctum::actingAs($owner);

    $this->patchJson("/api/v1/issues/{$issue->id}/move", [
        'status_id' => $foreignStatus->id,
    ])->assertStatus(422)->assertJsonValidationErrors('status_id');

    $this->patchJson("/api/v1/issues/{$issue->id}/move", [
        'position' => 1,
    ])->assertStatus(422)->assertJsonValidationErrors('status_id');

    expect($issue->refresh()->status_id)->toBe(
        $project->workflowStatuses()->where('name', 'Backlog')->firstOrFail()->id,
    );
});

it('forbids users that are not workspace members from moving issues', function () {
    $owner = User::factory()->create();
    $workspace = moveTestWorkspace($owner);
    $project = moveTestProject($workspace, $owner);

    $issue = app(IssueService::class)->create($project, $owner, [
        'title' => 'Protected task',
        'type' => 'task',
    ]);

    $outsider = User::factory()->create();

    Sanctum::actingAs($outsider);

    $this->patchJson("/api/v1/issues/{$issue->id}/move", [
        'status_id' => $project->workflowStatuses()->where('name', 'Done')->firstOrFail()->id,
    ])->assertForbidden();
});
