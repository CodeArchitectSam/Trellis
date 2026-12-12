<?php

use App\Models\Project;
use App\Models\User;
use App\Models\WorkflowStatus;
use App\Models\Workspace;
use App\Services\Issues\IssueService;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function issueTestWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function issueTestProject(Workspace $workspace, User $creator, string $key = 'ECOM'): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => "Project {$key}",
        'key' => $key,
    ]);
}

function issueTestStatus(Project $project, string $name): WorkflowStatus
{
    return $project->workflowStatuses()->where('name', $name)->firstOrFail();
}

it('creates issues with sequential numbers and the default lowest-position status', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);
    $backlog = $project->workflowStatuses()->orderBy('position')->firstOrFail();

    Sanctum::actingAs($owner);

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'First task',
        'type' => 'task',
    ])->assertCreated()
        ->assertJsonPath('data.key', 'ECOM-1')
        ->assertJsonPath('data.issue_number', 1)
        ->assertJsonPath('data.status_id', $backlog->id)
        ->assertJsonPath('data.priority', 'medium')
        ->assertJsonPath('data.reporter_id', $owner->id)
        ->assertJsonPath('data.subtasks_count', 0)
        ->assertJsonPath('data.completed_subtasks_count', 0);

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Second task',
        'type' => 'task',
        'priority' => 'urgent',
    ])->assertCreated()
        ->assertJsonPath('data.key', 'ECOM-2')
        ->assertJsonPath('data.issue_number', 2)
        ->assertJsonPath('data.priority', 'urgent');

    expect($project->refresh()->issue_counter)->toBe(2);

    $otherProject = issueTestProject($workspace, $owner, 'OTHR');
    $foreignStatus = issueTestStatus($otherProject, 'Done');

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Bad status',
        'type' => 'task',
        'status_id' => $foreignStatus->id,
    ])->assertStatus(422)->assertJsonValidationErrors('status_id');
});

it('enforces the epic, story, task, bug and subtask hierarchy', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);
    $otherProject = issueTestProject($workspace, $owner, 'OTHR');

    Sanctum::actingAs($owner);

    $create = fn (array $payload) => $this->postJson("/api/v1/projects/{$project->id}/issues", $payload);

    $epic = $create(['title' => 'Payments epic', 'type' => 'epic'])->assertCreated()->json('data');
    $story = $create(['title' => 'Checkout story', 'type' => 'story', 'parent_id' => $epic['id']])
        ->assertCreated()
        ->json('data');
    $task = $create(['title' => 'Checkout task', 'type' => 'task', 'parent_id' => $epic['id']])
        ->assertCreated()
        ->json('data');

    $create(['title' => 'Invalid epic', 'type' => 'epic', 'parent_id' => $story['id']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    $create(['title' => 'Orphan subtask', 'type' => 'subtask'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    $create(['title' => 'Epic subtask', 'type' => 'subtask', 'parent_id' => $epic['id']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    $create(['title' => 'Story child', 'type' => 'story', 'parent_id' => $story['id']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    $subtask = $create(['title' => 'Wire the form', 'type' => 'subtask', 'parent_id' => $task['id']])
        ->assertCreated()
        ->json('data');

    $foreignIssue = app(IssueService::class)->create($otherProject, $owner, [
        'title' => 'Foreign task',
        'type' => 'task',
    ]);

    $create(['title' => 'Foreign parent', 'type' => 'story', 'parent_id' => $foreignIssue->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('parent_id');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$subtask['id']}", [
        'parent_id' => $epic['id'],
    ])->assertStatus(422)->assertJsonValidationErrors('parent_id');
});

it('reports child progress counts on the issue resource', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);
    $story = app(IssueService::class)->create($project, $owner, [
        'title' => 'Checkout story',
        'type' => 'story',
    ]);

    $first = app(IssueService::class)->create($project, $owner, [
        'title' => 'First subtask',
        'type' => 'subtask',
        'parent_id' => $story->id,
    ]);
    app(IssueService::class)->create($project, $owner, [
        'title' => 'Second subtask',
        'type' => 'subtask',
        'parent_id' => $story->id,
    ]);

    $done = issueTestStatus($project, 'Done');
    $first->update(['status_id' => $done->id]);

    Sanctum::actingAs($owner);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$story->id}")
        ->assertOk()
        ->assertJsonPath('data.subtasks_count', 2)
        ->assertJsonPath('data.completed_subtasks_count', 1);
});

it('validates and stores custom field values during issue create and update', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $select = $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Environment',
        'field_type' => 'select',
        'options' => ['Production', 'Staging'],
        'is_required' => true,
    ])->assertCreated()->json('data');

    $estimate = $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Estimate',
        'field_type' => 'number',
    ])->assertCreated()->json('data');

    $dueDate = $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Due date',
        'field_type' => 'date',
    ])->assertCreated()->json('data');

    $reviewer = $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Reviewer',
        'field_type' => 'user',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Missing required field',
        'type' => 'task',
    ])->assertStatus(422)->assertJsonValidationErrors('custom_fields');

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Invalid option',
        'type' => 'task',
        'custom_fields' => [
            ['custom_field_id' => $select['id'], 'value' => 'Nowhere'],
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('custom_fields.0.value');

    $response = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Deploy release',
        'type' => 'task',
        'custom_fields' => [
            ['custom_field_id' => $select['id'], 'value' => 'Production'],
            ['custom_field_id' => $estimate['id'], 'value' => 5],
            ['custom_field_id' => $dueDate['id'], 'value' => '2026-12-31'],
            ['custom_field_id' => $reviewer['id'], 'value' => $owner->id],
        ],
    ])->assertCreated()->assertJsonCount(4, 'data.custom_field_values');

    $issueId = $response->json('data.id');

    $this->assertDatabaseHas('issue_custom_field_values', [
        'issue_id' => $issueId,
        'custom_field_id' => $select['id'],
        'value' => 'Production',
    ]);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issueId}/custom-field-values")
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issueId}", [
        'custom_fields' => [
            ['custom_field_id' => $estimate['id'], 'value' => 8],
        ],
    ])->assertOk();

    $this->assertDatabaseHas('issue_custom_field_values', [
        'issue_id' => $issueId,
        'custom_field_id' => $estimate['id'],
        'value' => '8',
    ]);

    $this->putJson(
        "/api/v1/projects/{$project->id}/issues/{$issueId}/custom-field-values/{$select['id']}",
        ['value' => 'Staging'],
    )->assertOk()->assertJsonPath('data.value', 'Staging');

    $this->deleteJson(
        "/api/v1/projects/{$project->id}/issues/{$issueId}/custom-field-values/{$select['id']}",
    )->assertStatus(422)->assertJsonValidationErrors('value');

    $this->deleteJson(
        "/api/v1/projects/{$project->id}/issues/{$issueId}/custom-field-values/{$estimate['id']}",
    )->assertNoContent();

    $this->assertDatabaseMissing('issue_custom_field_values', [
        'issue_id' => $issueId,
        'custom_field_id' => $estimate['id'],
    ]);
});

it('lets workspace members work with issues but reserves custom field management for admins', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => 'member',
    ]);

    $outsider = User::factory()->create();

    Sanctum::actingAs($member);

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Member issue',
        'type' => 'task',
    ])->assertCreated();

    $this->getJson("/api/v1/projects/{$project->id}/custom-fields")->assertOk();

    $this->postJson("/api/v1/projects/{$project->id}/custom-fields", [
        'name' => 'Environment',
        'field_type' => 'text',
    ])->assertForbidden();

    Sanctum::actingAs($outsider);

    $this->getJson("/api/v1/projects/{$project->id}/issues")->assertForbidden();
});
