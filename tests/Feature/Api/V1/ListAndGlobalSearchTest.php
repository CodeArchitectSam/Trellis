<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('searches project issues by key, number, or description and supports sorting and unassigned filters', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'SHOP');

    Sanctum::actingAs($owner);

    $first = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Configure Stripe webhook',
        'description' => 'Validate webhook signatures cleanly.',
        'type' => 'task',
        'priority' => 'low',
    ])->assertCreated()->json('data');

    $second = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Fix checkout race condition',
        'description' => 'Guard duplicate payment submission.',
        'type' => 'bug',
        'priority' => 'urgent',
        'assignee_id' => $owner->id,
    ])->assertCreated()->json('data');

    $this->getJson("/api/v1/projects/{$project->id}/issues?search=SHOP-2")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $second['id']);

    $this->getJson("/api/v1/projects/{$project->id}/issues?search=%231")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $first['id']);

    $this->getJson("/api/v1/projects/{$project->id}/issues?search=signatures")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $first['id']);

    $this->getJson("/api/v1/projects/{$project->id}/issues?unassigned=1&backlog=1")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $first['id']);

    $this->getJson("/api/v1/projects/{$project->id}/issues?sort_by=priority&sort_dir=desc")
        ->assertOk()
        ->assertJsonPath('data.0.id', $second['id'])
        ->assertJsonPath('data.1.id', $first['id']);
});

it('searches projects and issues across accessible workspaces and scopes authorization', function () {
    $owner = User::factory()->create();
    $workspaceOne = issueTestWorkspace($owner);
    $projectOne = issueTestProject($workspaceOne, $owner, 'CORE');

    $otherUser = User::factory()->create();
    $workspaceTwo = issueTestWorkspace($otherUser);
    $projectTwo = issueTestProject($workspaceTwo, $otherUser, 'SEC');

    Sanctum::actingAs($owner);

    $issueOne = $this->postJson("/api/v1/projects/{$projectOne->id}/issues", [
        'title' => 'Implement global search modal',
        'description' => 'Command palette keyboard shortcut support.',
        'type' => 'story',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($otherUser);

    $this->postJson("/api/v1/projects/{$projectTwo->id}/issues", [
        'title' => 'Implement secret vault',
        'type' => 'task',
    ])->assertCreated();

    Sanctum::actingAs($owner);

    $this->getJson('/api/v1/search?q=CORE-1')
        ->assertOk()
        ->assertJsonCount(1, 'data.issues')
        ->assertJsonPath('data.issues.0.id', $issueOne['id'])
        ->assertJsonPath('data.issues.0.project.key', 'CORE');

    $this->getJson('/api/v1/search?q=CORE')
        ->assertOk()
        ->assertJsonCount(1, 'data.projects')
        ->assertJsonPath('data.projects.0.id', $projectOne['id']);

    $this->getJson('/api/v1/search?q=Implement')
        ->assertOk()
        ->assertJsonCount(1, 'data.issues')
        ->assertJsonPath('data.issues.0.id', $issueOne['id']);

    $this->getJson("/api/v1/search?q=Implement&workspace_id={$workspaceTwo->id}")
        ->assertForbidden();

    $this->getJson('/api/v1/search?q=')
        ->assertUnprocessable();
});
