<?php

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('builds sprint burndown, velocity, and workload reports for a project', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Platform',
        'key' => 'PLAT',
    ]);

    $done = $project->workflowStatuses()->where('category', 'done')->firstOrFail();

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
        'starts_at' => now()->subDays(5)->toDateString(),
        'ends_at' => now()->addDays(2)->toDateString(),
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/start")
        ->assertOk();

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Completed story',
        'type' => 'story',
        'status_id' => $done->id,
        'sprint_id' => $sprint['id'],
        'story_points' => 5,
        'assignee_id' => $owner->id,
    ])->assertCreated();

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Overdue task',
        'type' => 'task',
        'sprint_id' => $sprint['id'],
        'story_points' => 3,
        'start_date' => now()->subDays(4)->toDateString(),
        'due_date' => now()->subDay()->toDateString(),
    ])->assertCreated();

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/complete", [
        'move_incomplete_to' => 'backlog',
    ])->assertOk();

    $this->getJson("/api/v1/projects/{$project->id}/reports?sprint_id={$sprint['id']}")
        ->assertOk()
        ->assertJsonPath('data.velocity.average_points', 5)
        ->assertJsonPath('data.velocity.average_issues', 1)
        ->assertJsonPath('data.burndown.sprint.id', $sprint['id'])
        ->assertJsonPath('data.summary.total_issues', 2)
        ->assertJsonPath('data.summary.overdue_count', 1)
        ->assertJsonPath('data.summary.by_category.done', 1);
});

it('sends mention, assignment, and comment notifications and marks them read', function () {
    $owner = User::factory()->create(['name' => 'Alice Lead']);
    $teammate = User::factory()->create(['name' => 'Bob Dev']);
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $workspace->memberships()->create([
        'user_id' => $teammate->id,
        'role' => WorkspaceRole::Member,
    ]);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Platform',
        'key' => 'PLAT',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Investigate latency',
        'type' => 'bug',
        'assignee_id' => $teammate->id,
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => "Hey @[{$teammate->name}](user:{$teammate->id}), please check the logs.",
    ])->assertCreated();

    Sanctum::actingAs($teammate);

    $list = $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 2)
        ->json('data');

    expect($list)->toHaveCount(2);

    $this->postJson("/api/v1/notifications/{$list[0]['id']}/read")
        ->assertOk();

    $this->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 1);

    $this->postJson('/api/v1/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('meta.unread_count', 0);
});
