<?php

use App\Enums\WorkspaceRole;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkflowStatus;
use App\Models\Workspace;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function trellisWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function trellisProject(Workspace $workspace, User $creator): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => 'Commerce',
        'key' => 'ECOM',
    ]);
}

it('requires authentication for the v1 api', function () {
    $this->getJson('/api/v1/workspaces')->assertUnauthorized();
});

it('creates a workspace and registers the creator as admin', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/workspaces', [
        'name' => 'Acme Corp',
        'description' => 'Our company workspace',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Acme Corp')
        ->assertJsonPath('data.current_user_role', 'admin')
        ->assertJsonPath('data.members_count', 1);

    $this->assertDatabaseHas('workspace_members', [
        'user_id' => $user->id,
        'role' => WorkspaceRole::Admin->value,
    ]);
});

it('seeds the seven default workflow statuses when a project is created', function () {
    $owner = User::factory()->create();
    $workspace = trellisWorkspace($owner);
    Sanctum::actingAs($owner);

    $response = $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
        'name' => 'Ecommerce Platform',
        'key' => 'ecom',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.key', 'ECOM')
        ->assertJsonCount(7, 'data.workflow_statuses');

    $statuses = Project::query()->firstOrFail()->workflowStatuses()->get();

    expect($statuses->pluck('name')->all())
        ->toBe(['Backlog', 'In Progress', 'Code Review', 'QA', 'UAT', 'Production', 'Done'])
        ->and($statuses->pluck('position')->all())
        ->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and($statuses->pluck('category')->map->value->all())
        ->toBe(['todo', 'in_progress', 'in_progress', 'in_progress', 'in_progress', 'in_progress', 'done']);
});

it('lets workspace admins create, rename, reorder and recategorise statuses', function () {
    $owner = User::factory()->create();
    $workspace = trellisWorkspace($owner);
    $project = trellisProject($workspace, $owner);
    Sanctum::actingAs($owner);

    $createResponse = $this->postJson("/api/v1/projects/{$project->id}/workflow-statuses", [
        'name' => 'Blocked',
        'category' => 'in_progress',
        'color' => '#ef4444',
    ]);

    $createResponse->assertCreated()
        ->assertJsonPath('data.name', 'Blocked')
        ->assertJsonPath('data.position', 8);

    $blocked = WorkflowStatus::query()->where('name', 'Blocked')->firstOrFail();

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/{$blocked->id}", [
        'name' => 'On Hold',
        'category' => 'todo',
        'position' => 2,
    ])->assertOk()
        ->assertJsonPath('data.name', 'On Hold')
        ->assertJsonPath('data.category', 'todo')
        ->assertJsonPath('data.position', 2);

    $orderedIds = $project->workflowStatuses()->pluck('id')->all();
    $newOrder = array_values(array_diff($orderedIds, [$blocked->id]));
    $newOrder[] = $blocked->id;

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/reorder", [
        'status_ids' => $newOrder,
    ])->assertOk();

    $statuses = $project->workflowStatuses()->get();

    expect($statuses->pluck('position')->all())->toBe(range(1, 8))
        ->and($statuses->pluck('id')->all())->toBe($newOrder);

    $this->deleteJson("/api/v1/projects/{$project->id}/workflow-statuses/{$blocked->id}")
        ->assertNoContent();

    expect($project->workflowStatuses()->pluck('position')->all())
        ->toBe(range(1, 7));
});

it('blocks deleting a status that still has issues unless a target status is provided', function () {
    $owner = User::factory()->create();
    $workspace = trellisWorkspace($owner);
    $project = trellisProject($workspace, $owner);

    $backlog = $project->workflowStatuses()->where('name', 'Backlog')->firstOrFail();
    $done = $project->workflowStatuses()->where('name', 'Done')->firstOrFail();

    DB::table('issues')->insert([
        'project_id' => $project->id,
        'status_id' => $backlog->id,
        'issue_number' => 1,
        'title' => 'Issue in the backlog',
        'type' => 'task',
        'priority' => 'medium',
        'position' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs($owner);

    $url = "/api/v1/projects/{$project->id}/workflow-statuses/{$backlog->id}";

    $this->deleteJson($url)
        ->assertStatus(422)
        ->assertJsonValidationErrors('target_status_id');

    $this->deleteJson($url, ['target_status_id' => $done->id])
        ->assertNoContent();

    $this->assertDatabaseHas('issues', ['status_id' => $done->id]);
    $this->assertDatabaseMissing('workflow_statuses', ['id' => $backlog->id]);

    expect($project->workflowStatuses()->pluck('position')->all())
        ->toBe(range(1, 6));
});

it('lets workspace members view statuses but not manage them', function () {
    $owner = User::factory()->create();
    $workspace = trellisWorkspace($owner);
    $project = trellisProject($workspace, $owner);

    $member = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $member->id,
        'role' => WorkspaceRole::Member,
    ]);

    Sanctum::actingAs($member);

    $status = $project->workflowStatuses()->firstOrFail();

    $this->getJson("/api/v1/projects/{$project->id}/workflow-statuses")
        ->assertOk()
        ->assertJsonCount(7, 'data');

    $this->postJson("/api/v1/projects/{$project->id}/workflow-statuses", [
        'name' => 'Blocked',
        'category' => 'in_progress',
    ])->assertForbidden();

    $this->patchJson("/api/v1/projects/{$project->id}/workflow-statuses/{$status->id}", [
        'name' => 'Renamed',
    ])->assertForbidden();

    $this->deleteJson("/api/v1/projects/{$project->id}/workflow-statuses/{$status->id}")
        ->assertForbidden();
});

it('lets admins manage workspace members and protects the workspace owner', function () {
    $owner = User::factory()->create();
    $workspace = trellisWorkspace($owner);
    $ownerMembership = $workspace->memberships()->where('user_id', $owner->id)->firstOrFail();

    $newMember = User::factory()->create();
    Sanctum::actingAs($owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/members", [
        'email' => $newMember->email,
        'role' => 'member',
    ])->assertCreated()
        ->assertJsonPath('data.role', 'member')
        ->assertJsonPath('data.user.email', $newMember->email);

    $this->patchJson("/api/v1/workspaces/{$workspace->id}/members/{$newMember->id}", [
        'role' => 'admin',
    ])->assertOk()
        ->assertJsonPath('data.role', 'admin');

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/members/{$ownerMembership->id}")
        ->assertStatus(422)
        ->assertJsonValidationErrors('member');
});
