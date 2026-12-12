<?php

use App\Models\User;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('links uploaded attachments to comments and worklogs and exposes them on issue show', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme Workspace']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core Platform',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $issueA = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Inspect pump coordinate bug',
        'type' => 'bug',
    ])->assertCreated()->json('data');

    $issueB = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Another issue',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $comment = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issueA['id']}/comments", [
        'body' => 'Screenshot attached below.',
    ])->assertCreated()->json('data');

    $worklog = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issueA['id']}/worklogs", [
        'minutes' => 90,
        'logged_at' => '2026-12-09',
        'description' => 'Debugged GPS metadata.',
    ])->assertCreated()->json('data');

    $this->post("/api/v1/projects/{$project->id}/issues/{$issueA['id']}/attachments", [
        'file' => UploadedFile::fake()->image('comment-shot.png'),
        'comment_id' => $comment['id'],
    ])->assertCreated()
        ->assertJsonPath('data.comment_id', $comment['id'])
        ->assertJsonPath('data.worklog_id', null);

    $this->post("/api/v1/projects/{$project->id}/issues/{$issueA['id']}/attachments", [
        'file' => UploadedFile::fake()->create('gps-trace.txt', 10),
        'worklog_id' => $worklog['id'],
    ])->assertCreated()
        ->assertJsonPath('data.worklog_id', $worklog['id'])
        ->assertJsonPath('data.comment_id', null);

    // Reject linking to a comment belonging to another issue
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issueB['id']}/attachments", [
        'file' => UploadedFile::fake()->create('wrong.txt', 5),
        'comment_id' => $comment['id'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['comment_id']);

    $detail = $this->getJson("/api/v1/projects/{$project->id}/issues/{$issueA['id']}")
        ->assertOk()
        ->json('data');

    expect($detail['attachments'])->toHaveCount(2)
        ->and($detail['comments'][0]['attachments'])->toHaveCount(1)
        ->and($detail['comments'][0]['attachments'][0]['original_name'])->toBe('comment-shot.png')
        ->and($detail['worklogs'][0]['attachments'])->toHaveCount(1)
        ->and($detail['worklogs'][0]['attachments'][0]['original_name'])->toBe('gps-trace.txt');
});
