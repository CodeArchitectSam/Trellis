<?php

use App\Enums\ProjectRole;
use App\Enums\WorkspaceRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('grants project admins full project control without workspace admin privileges', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $projectA = issueTestProject($workspace, $owner, 'PRJA');
    $projectB = issueTestProject($workspace, $owner, 'PRJB');

    $projectAdmin = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $projectAdmin->id,
        'role' => WorkspaceRole::Member,
    ]);

    Sanctum::actingAs($owner);

    $ownersIssueInA = $this->postJson("/api/v1/projects/{$projectA->id}/issues", [
        'title' => 'Owner issue in A',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $membership = $this->postJson("/api/v1/projects/{$projectA->id}/members", [
        'user_id' => $projectAdmin->id,
        'role' => ProjectRole::Admin->value,
    ])
        ->assertCreated()
        ->assertJsonPath('data.role', ProjectRole::Admin->value)
        ->json('data');

    Sanctum::actingAs($projectAdmin);

    $this->getJson("/api/v1/projects/{$projectA->id}")
        ->assertOk()
        ->assertJsonPath('meta.role', ProjectRole::Admin->value)
        ->assertJsonPath('meta.can_manage', true)
        ->assertJsonPath('meta.permissions.can_manage_members', true);

    $this->postJson("/api/v1/projects/{$projectA->id}/workflow-statuses", [
        'name' => 'Blocked',
        'category' => 'in_progress',
    ])->assertCreated();

    $this->postJson("/api/v1/projects/{$projectA->id}/sprints", [
        'name' => 'Sprint Alpha',
    ])->assertCreated();

    // Project admin can delete another user's issue inside Project A.
    $this->deleteJson("/api/v1/projects/{$projectA->id}/issues/{$ownersIssueInA['id']}")
        ->assertNoContent();

    // Still restricted to regular member on Project B.
    $this->postJson("/api/v1/projects/{$projectB->id}/workflow-statuses", [
        'name' => 'Unauthorized',
        'category' => 'in_progress',
    ])->assertForbidden();

    // Cannot remove own admin membership if not a workspace admin.
    $this->deleteJson("/api/v1/projects/{$projectA->id}/members/{$membership['id']}")
        ->assertUnprocessable();
});

it('enforces read-only viewer restrictions while allowing view, watch, and reactions', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'VIEW');

    $viewer = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $viewer->id,
        'role' => WorkspaceRole::Member,
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Inspect viewer behavior',
        'type' => 'story',
    ])->assertCreated()->json('data');

    $comment = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Please review this ticket.',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/members", [
        'user_id' => $viewer->id,
        'role' => ProjectRole::Viewer->value,
    ])->assertCreated();

    Sanctum::actingAs($viewer);

    $this->getJson("/api/v1/projects/{$project->id}")
        ->assertOk()
        ->assertJsonPath('meta.role', ProjectRole::Viewer->value)
        ->assertJsonPath('meta.can_manage', false)
        ->assertJsonPath('meta.permissions.can_create_issues', false);

    $this->getJson("/api/v1/projects/{$project->id}/issues")
        ->assertOk();

    $this->getJson("/api/v1/projects/{$project->id}/reports")
        ->assertOk();

    // Viewers can self-watch and react to comments.
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers")
        ->assertOk()
        ->assertJsonPath('meta.is_watching', true);

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}/reactions", [
        'emoji' => '👀',
    ])->assertOk();

    // Viewers cannot create/edit/comment/log work/move issues.
    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Should fail',
        'type' => 'task',
    ])->assertForbidden();

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'title' => 'Blocked edit',
    ])->assertForbidden();

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Blocked comment',
    ])->assertForbidden();

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/worklogs", [
        'minutes' => 30,
    ])->assertForbidden();
});

it('isolates private projects from uninvited workspace members across API and search', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);

    $invited = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $invited->id,
        'role' => WorkspaceRole::Member,
    ]);

    $outsider = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $outsider->id,
        'role' => WorkspaceRole::Member,
    ]);

    Sanctum::actingAs($owner);

    $privateProject = $this->postJson("/api/v1/workspaces/{$workspace->id}/projects", [
        'name' => 'Secret Roadmap',
        'key' => 'PRIV',
        'is_private' => true,
    ])
        ->assertCreated()
        ->assertJsonPath('data.is_private', true)
        ->json('data');

    $secretIssue = $this->postJson("/api/v1/projects/{$privateProject['id']}/issues", [
        'title' => 'Confidential launch plan',
        'type' => 'epic',
    ])->assertCreated()->json('data');

    $membership = $this->postJson("/api/v1/projects/{$privateProject['id']}/members", [
        'user_id' => $invited->id,
        'role' => ProjectRole::Member->value,
    ])->assertCreated()->json('data');

    // Uninvited workspace member cannot see or access private project or search results.
    Sanctum::actingAs($outsider);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/projects")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson("/api/v1/projects/{$privateProject['id']}")
        ->assertForbidden();

    $this->getJson("/api/v1/projects/{$privateProject['id']}/issues/{$secretIssue['id']}")
        ->assertForbidden();

    $this->getJson('/api/v1/search?q=Confidential')
        ->assertOk()
        ->assertJsonCount(0, 'data.projects')
        ->assertJsonCount(0, 'data.issues');

    // Invited member has full access & search visibility.
    Sanctum::actingAs($invited);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/projects")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/projects/{$privateProject['id']}")
        ->assertOk();

    $this->getJson('/api/v1/search?q=Confidential')
        ->assertOk()
        ->assertJsonCount(1, 'data.issues');

    // Removing explicit membership immediately revokes private project access.
    Sanctum::actingAs($owner);

    $this->deleteJson("/api/v1/projects/{$privateProject['id']}/members/{$membership['id']}")
        ->assertNoContent();

    Sanctum::actingAs($invited);

    $this->getJson("/api/v1/projects/{$privateProject['id']}")
        ->assertForbidden();
});
