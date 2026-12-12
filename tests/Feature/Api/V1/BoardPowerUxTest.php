<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('stores and updates wip_limit on workflow statuses and rejects invalid values', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $created = $this->postJson("/api/v1/projects/{$project->id}/workflow-statuses", [
        'name' => 'Review Queue',
        'category' => 'in_progress',
        'color' => '#3b82f6',
        'wip_limit' => 3,
    ])
        ->assertCreated()
        ->assertJsonPath('data.wip_limit', 3)
        ->json('data');

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/{$created['id']}", [
        'wip_limit' => 5,
    ])
        ->assertOk()
        ->assertJsonPath('data.wip_limit', 5);

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/{$created['id']}", [
        'wip_limit' => null,
    ])
        ->assertOk()
        ->assertJsonPath('data.wip_limit', null);

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/{$created['id']}", [
        'wip_limit' => 0,
    ])->assertUnprocessable();
});

it('bulk updates issues and logs activity while rejecting cross-project issue ids', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);
    $otherProject = issueTestProject($workspace, $owner, 'OTHER');

    $assignee = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $assignee->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
    ])->assertCreated()->json('data');

    $first = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'First task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $second = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Second task',
        'type' => 'bug',
    ])->assertCreated()->json('data');

    $foreign = $this->postJson("/api/v1/projects/{$otherProject->id}/issues", [
        'title' => 'Other project issue',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $done = issueTestStatus($project, 'Done');

    $this->postJson("/api/v1/projects/{$project->id}/issues/bulk", [
        'action' => 'update',
        'issue_ids' => [$first['id'], $foreign['id']],
        'status_id' => $done->id,
    ])->assertUnprocessable();

    $this->postJson("/api/v1/projects/{$project->id}/issues/bulk", [
        'action' => 'update',
        'issue_ids' => [$first['id'], $second['id']],
        'status_id' => $done->id,
        'assignee_id' => $assignee->id,
        'sprint_id' => $sprint['id'],
        'priority' => 'urgent',
    ])
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.status_id', $done->id)
        ->assertJsonPath('data.1.priority', 'urgent');

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $first['id'],
        'field' => 'status_id',
        'new_value' => (string) $done->id,
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $second['id'],
        'field' => 'sprint_id',
        'new_value' => (string) $sprint['id'],
    ]);
});

it('enforces delete policy on bulk delete and deletes authorized issues atomically', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $ownersIssue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Owner issue',
        'type' => 'task',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($member);

    $membersIssue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Member issue',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/issues/bulk", [
        'action' => 'delete',
        'issue_ids' => [$membersIssue['id'], $ownersIssue['id']],
    ])->assertForbidden();

    $this->assertDatabaseHas('issues', ['id' => $membersIssue['id']]);
    $this->assertDatabaseHas('issues', ['id' => $ownersIssue['id']]);

    Sanctum::actingAs($owner);

    $this->postJson("/api/v1/projects/{$project->id}/issues/bulk", [
        'action' => 'delete',
        'issue_ids' => [$membersIssue['id'], $ownersIssue['id']],
    ])
        ->assertOk()
        ->assertJsonPath('meta.deleted_count', 2);

    $this->assertDatabaseMissing('issues', ['id' => $membersIssue['id']]);
    $this->assertDatabaseMissing('issues', ['id' => $ownersIssue['id']]);
});
