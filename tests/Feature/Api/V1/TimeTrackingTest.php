<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('tracks estimates, logs work, adjusts remaining estimate, and rolls up project reports', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'TIME');

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Implement billing invoices',
        'type' => 'story',
        'assignee_id' => $member->id,
        'original_estimate_minutes' => 240,
    ])
        ->assertCreated()
        ->assertJsonPath('data.original_estimate_minutes', 240)
        ->assertJsonPath('data.remaining_estimate_minutes', 240)
        ->assertJsonPath('data.logged_minutes', 0)
        ->json('data');

    Sanctum::actingAs($member);

    $worklog = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 90,
        'logged_at' => '2026-12-09',
        'description' => 'Drafted invoice PDF layout',
    ])
        ->assertCreated()
        ->assertJsonPath('data.minutes', 90)
        ->assertJsonPath('data.logged_at', '2026-12-09')
        ->json('data');

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonPath('data.logged_minutes', 90)
        ->assertJsonPath('data.remaining_estimate_minutes', 150)
        ->assertJsonCount(1, 'data.worklogs');

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'remaining_estimate_minutes',
        'old_value' => '240',
        'new_value' => '150',
    ]);

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs/{$worklog['id']}", [
        'minutes' => 120,
        'description' => 'Drafted PDF layout and tax summary',
    ])
        ->assertOk()
        ->assertJsonPath('data.minutes', 120);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonPath('data.logged_minutes', 120)
        ->assertJsonPath('data.remaining_estimate_minutes', 120);

    $this->getJson("/api/v1/projects/{$project->id}/reports")
        ->assertOk()
        ->assertJsonPath('data.summary.time_tracking.estimated_minutes', 240)
        ->assertJsonPath('data.summary.time_tracking.logged_minutes', 120)
        ->assertJsonPath('data.summary.time_tracking.remaining_minutes', 120)
        ->assertJsonPath('data.summary.workload.0.logged_minutes', 120);
});

it('enforces author or admin permissions for editing and deleting worklogs', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'AUTH');

    $author = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $author->id,
        'role' => 'member',
    ]);

    $peer = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $peer->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Verify permissions',
        'type' => 'task',
        'original_estimate_minutes' => 120,
    ])->assertCreated()->json('data');

    Sanctum::actingAs($author);

    $worklog = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 30,
    ])->assertCreated()->json('data');

    Sanctum::actingAs($peer);

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs/{$worklog['id']}", [
        'minutes' => 45,
    ])->assertForbidden();

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs/{$worklog['id']}")
        ->assertForbidden();

    Sanctum::actingAs($owner);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs/{$worklog['id']}")
        ->assertNoContent();

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonPath('data.logged_minutes', 0)
        ->assertJsonPath('data.remaining_estimate_minutes', 120);
});
