<?php

use App\Models\User;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('stores story points, due dates, and labels and records planning activity', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $label = $this->postJson("/api/v1/projects/{$project->id}/labels", [
        'name' => 'backend',
        'color' => '#3b82f6',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'backend')
        ->json('data');

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Implement planning fields',
        'type' => 'story',
        'story_points' => 5,
        'due_date' => '2026-12-20',
        'label_ids' => [$label['id']],
    ])->assertCreated()
        ->assertJsonPath('data.story_points', 5)
        ->assertJsonPath('data.due_date', '2026-12-20')
        ->assertJsonCount(1, 'data.labels')
        ->json('data');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'story_points' => 8,
        'due_date' => '2026-12-25',
    ])->assertOk()
        ->assertJsonPath('data.story_points', 8)
        ->assertJsonPath('data.due_date', '2026-12-25');

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'story_points',
        'old_value' => '5',
        'new_value' => '8',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'due_date',
        'old_value' => '2026-12-20',
        'new_value' => '2026-12-25',
    ]);

    $this->getJson("/api/v1/projects/{$project->id}/issues?label_id={$label['id']}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $issue['id']);
});

it('uploads, downloads, and deletes issue attachments', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Attach spec',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $file = UploadedFile::fake()->create('spec.pdf', 120, 'application/pdf');

    $attachment = $this->post(
        "/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments",
        ['file' => $file],
        ['Accept' => 'application/json'],
    )->assertCreated()
        ->assertJsonPath('data.original_name', 'spec.pdf')
        ->json('data');

    $this->get("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments/{$attachment['id']}/download")
        ->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/attachments/{$attachment['id']}")
        ->assertNoContent();

    $this->assertDatabaseMissing('issue_attachments', ['id' => $attachment['id']]);
});

it('creates reciprocal issue links and prevents duplicate inverse links', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $first = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Blocker task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $second = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Dependent task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $link = $this->postJson("/api/v1/projects/{$project->id}/issues/{$first['id']}/links", [
        'target_issue_id' => $second['id'],
        'type' => 'blocks',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'blocks')
        ->assertJsonPath('data.issue.id', $second['id'])
        ->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$second['id']}/links", [
        'target_issue_id' => $first['id'],
        'type' => 'is_blocked_by',
    ])->assertStatus(422)->assertJsonValidationErrors('target_issue_id');

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$second['id']}")
        ->assertOk()
        ->assertJsonCount(1, 'data.links')
        ->assertJsonPath('data.links.0.type', 'is_blocked_by')
        ->assertJsonPath('data.links.0.issue.id', $first['id']);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$second['id']}/links/{$link['id']}")
        ->assertNoContent();

    $this->assertDatabaseCount('issue_links', 0);
});
