<?php

use App\Models\User;
use App\Services\Issues\IssueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('records tracked field changes and exposes a unified detail payload', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $assignee = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $assignee->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
        'starts_at' => '2026-12-01',
        'ends_at' => '2026-12-14',
    ])->assertCreated()->json('data');

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Build checkout',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $backlog = issueTestStatus($project, 'Backlog');
    $done = issueTestStatus($project, 'Done');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'status_id' => $done->id,
        'assignee_id' => $assignee->id,
        'priority' => 'high',
        'sprint_id' => $sprint['id'],
    ])->assertOk();

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'user_id' => $owner->id,
        'field' => 'status_id',
        'old_value' => (string) $backlog->id,
        'new_value' => (string) $done->id,
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'assignee_id',
        'old_value' => null,
        'new_value' => (string) $assignee->id,
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'priority',
        'old_value' => 'medium',
        'new_value' => 'high',
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $issue['id'],
        'field' => 'sprint_id',
        'old_value' => null,
        'new_value' => (string) $sprint['id'],
    ]);

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'title' => 'Build checkout flow',
    ])->assertOk();

    $this->assertDatabaseCount('issue_activities', 4);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Build checkout flow')
        ->assertJsonPath('data.sprint.id', $sprint['id'])
        ->assertJsonCount(4, 'data.activities')
        ->assertJsonPath('data.activities.0.field', 'status_id')
        ->assertJsonPath('data.activities.0.user.id', $owner->id)
        ->assertJsonPath('data.sprints.0.id', $sprint['id'])
        ->assertJsonPath('data.custom_fields', []);
});

it('stores comments and lists them chronologically with their author', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    $issue = app(IssueService::class)->create($project, $owner, [
        'title' => 'Commentable task',
        'type' => 'task',
    ]);

    Sanctum::actingAs($member);

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue->id}/comments", [
        'body' => 'Looks good to me.',
    ])->assertCreated()
        ->assertJsonPath('data.body', 'Looks good to me.')
        ->assertJsonPath('data.user.id', $member->id);

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue->id}/comments", [
        'body' => '',
    ])->assertStatus(422)->assertJsonValidationErrors('body');

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue->id}/comments")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.name', $member->name);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.comments');
});

it('renders subtask progress and records status categories through the detail endpoint', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $story = app(IssueService::class)->create($project, $owner, [
        'title' => 'Checkout story',
        'type' => 'story',
    ]);

    $first = app(IssueService::class)->create($project, $owner, [
        'title' => 'Wire the form',
        'type' => 'subtask',
        'parent_id' => $story->id,
    ]);

    $second = app(IssueService::class)->create($project, $owner, [
        'title' => 'Handle errors',
        'type' => 'subtask',
        'parent_id' => $story->id,
    ]);

    Sanctum::actingAs($owner);

    $done = issueTestStatus($project, 'Done');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$first->id}", [
        'status_id' => $done->id,
    ])->assertOk();

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$story->id}")
        ->assertOk()
        ->assertJsonPath('data.subtasks_count', 2)
        ->assertJsonPath('data.completed_subtasks_count', 1)
        ->assertJsonCount(2, 'data.subtasks')
        ->assertJsonPath('data.subtasks.0.id', $first->id)
        ->assertJsonPath('data.subtasks.0.status.category', 'done')
        ->assertJsonPath('data.subtasks.1.id', $second->id);
});

it('validates sprint ownership and embeds custom field definitions in the detail payload', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);
    $otherProject = issueTestProject($workspace, $owner, 'OTHR');

    Sanctum::actingAs($owner);

    $field = $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Environment',
        'field_type' => 'select',
        'options' => ['Production', 'Staging'],
    ])->assertCreated()->json('data');

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 2',
    ])->assertCreated()->json('data');

    $foreignSprint = $this->postJson("/api/v1/projects/{$otherProject->id}/sprints", [
        'name' => 'Foreign sprint',
    ])->assertCreated()->json('data');

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Deploy release',
        'type' => 'task',
        'sprint_id' => $sprint['id'],
    ])->assertCreated()
        ->assertJsonPath('data.sprint.id', $sprint['id'])
        ->assertJsonCount(1, 'data.custom_fields')
        ->assertJsonPath('data.custom_fields.0.id', $field['id'])
        ->json('data');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'sprint_id' => $foreignSprint['id'],
    ])->assertStatus(422)->assertJsonValidationErrors('sprint_id');

    $this->putJson(
        "/api/v1/projects/{$project->id}/issues/{$issue['id']}/custom-field-values/{$field['id']}",
        ['value' => 'Production'],
    )->assertCreated()->assertJsonPath('data.value', 'Production');

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonCount(1, 'data.custom_field_values')
        ->assertJsonPath('data.custom_field_values.0.value', 'Production')
        ->assertJsonCount(1, 'data.sprints');
});
