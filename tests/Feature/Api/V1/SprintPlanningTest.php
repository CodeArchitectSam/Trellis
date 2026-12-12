<?php

use App\Models\Project;
use App\Models\User;
use App\Models\WorkflowStatus;
use App\Models\Workspace;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function sprintTestWorkspace(User $owner): Workspace
{
    return app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
}

function sprintTestProject(Workspace $workspace, User $creator): Project
{
    return app(CreateProjectAction::class)->execute($workspace, $creator, [
        'name' => 'E-commerce',
        'key' => 'ECOM',
    ]);
}

function sprintTestStatus(Project $project, string $name): WorkflowStatus
{
    return $project->workflowStatuses()->where('name', $name)->firstOrFail();
}

/**
 * Create an issue in the given status for the sprint tests.
 */
function sprintTestIssue(int $projectId, string $title, int $statusId, ?int $sprintId = null): int
{
    $payload = [
        'title' => $title,
        'type' => 'task',
        'status_id' => $statusId,
    ];

    if ($sprintId !== null) {
        $payload['sprint_id'] = $sprintId;
    }

    return test()->postJson("/api/v1/projects/{$projectId}/issues", $payload)
        ->assertCreated()
        ->json('data.id');
}

it('creates planned sprints and allows exactly one active sprint per project', function () {
    $owner = User::factory()->create();
    $workspace = sprintTestWorkspace($owner);
    $project = sprintTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $first = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
        'starts_at' => '2026-12-01',
        'ends_at' => '2026-12-14',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'planned')
        ->assertJsonPath('data.issues_count', 0)
        ->assertJsonPath('data.completed_issues_count', 0)
        ->json('data');

    $second = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 2',
        'starts_at' => '2026-12-15',
        'ends_at' => '2026-12-28',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$first['id']}/start")
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$second['id']}/start")
        ->assertStatus(422)
        ->assertJsonValidationErrors('sprint');

    $this->getJson("/api/v1/projects/{$project->id}/sprints")
        ->assertOk()
        ->assertJsonPath('data.0.id', $first['id'])
        ->assertJsonPath('data.0.status', 'active')
        ->assertJsonPath('data.1.id', $second['id'])
        ->assertJsonPath('data.1.status', 'planned');
});

it('completes a sprint and moves every non-done issue back to the backlog', function () {
    $owner = User::factory()->create();
    $workspace = sprintTestWorkspace($owner);
    $project = sprintTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/start")
        ->assertOk();

    $doneIssue = sprintTestIssue(
        $project->id,
        'Shipped work',
        sprintTestStatus($project, 'Done')->id,
        $sprint['id'],
    );

    $inProgressIssue = sprintTestIssue(
        $project->id,
        'Still in progress',
        sprintTestStatus($project, 'Code Review')->id,
        $sprint['id'],
    );

    $productionIssue = sprintTestIssue(
        $project->id,
        'Stuck in production',
        sprintTestStatus($project, 'Production')->id,
        $sprint['id'],
    );

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/complete", [
        'move_incomplete_to' => 'backlog',
    ])->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('meta.moved_issues', 2)
        ->assertJsonPath('meta.target_sprint', null);

    $this->assertDatabaseHas('issues', [
        'id' => $doneIssue,
        'sprint_id' => $sprint['id'],
    ]);

    $this->assertDatabaseHas('issues', [
        'id' => $inProgressIssue,
        'sprint_id' => null,
    ]);

    $this->assertDatabaseHas('issues', [
        'id' => $productionIssue,
        'sprint_id' => null,
    ]);

    $this->assertDatabaseHas('issue_activities', [
        'issue_id' => $inProgressIssue,
        'field' => 'sprint_id',
        'new_value' => null,
    ]);
});

it('completes a sprint into the next planned sprint when requested', function () {
    $owner = User::factory()->create();
    $workspace = sprintTestWorkspace($owner);
    $project = sprintTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $current = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
        'starts_at' => '2026-12-01',
    ])->assertCreated()->json('data');

    $next = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 2',
        'starts_at' => '2026-12-15',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$current['id']}/start")
        ->assertOk();

    $issue = sprintTestIssue(
        $project->id,
        'Carried over',
        sprintTestStatus($project, 'QA')->id,
        $current['id'],
    );

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$current['id']}/complete", [
        'move_incomplete_to' => 'next',
    ])->assertOk()
        ->assertJsonPath('meta.moved_issues', 1)
        ->assertJsonPath('meta.target_sprint.id', $next['id']);

    $this->assertDatabaseHas('issues', [
        'id' => $issue,
        'sprint_id' => $next['id'],
    ]);
});

it('assigns and removes issues from a sprint through the top level issue endpoint', function () {
    $owner = User::factory()->create();
    $workspace = sprintTestWorkspace($owner);
    $project = sprintTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
    ])->assertCreated()->json('data');

    $issue = sprintTestIssue(
        $project->id,
        'Assignable task',
        sprintTestStatus($project, 'Backlog')->id,
    );

    $this->patchJson("/api/v1/issues/{$issue}", [
        'sprint_id' => $sprint['id'],
    ])->assertOk()
        ->assertJsonPath('data.sprint_id', $sprint['id']);

    $this->patchJson("/api/v1/issues/{$issue}", [
        'sprint_id' => null,
    ])->assertOk()
        ->assertJsonPath('data.sprint_id', null);
});

it('rejects completing a sprint that is not active', function () {
    $owner = User::factory()->create();
    $workspace = sprintTestWorkspace($owner);
    $project = sprintTestProject($workspace, $owner);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/complete", [
        'move_incomplete_to' => 'backlog',
    ])->assertStatus(422)->assertJsonValidationErrors('sprint');
});
