<?php

use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('runs workflow automation rules to auto-complete parent story when all subtasks reach done', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'AUTO');

    $done = issueTestStatus($project, 'Done');

    Sanctum::actingAs($owner);

    $rule = $this->postJson("/api/v1/projects/{$project->id}/automation-rules", [
        'name' => 'Complete parent when all subtasks finish',
        'trigger' => 'subtask_status_changed',
        'actions' => ['mode' => 'parent_done_when_all_subtasks_done'],
    ])->assertCreated()->json('data');

    $story = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Checkout experience',
        'type' => 'story',
    ])->assertCreated()->json('data');

    $subOne = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Subtask 1',
        'type' => 'subtask',
        'parent_id' => $story['id'],
    ])->assertCreated()->json('data');

    $subTwo = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Subtask 2',
        'type' => 'subtask',
        'parent_id' => $story['id'],
    ])->assertCreated()->json('data');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$subOne['id']}", [
        'status_id' => $done->id,
    ])->assertOk();

    // Story stays in Backlog because Subtask 2 is still open.
    expect(Issue::query()->findOrFail($story['id'])->status_id)->not->toBe($done->id);

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$subTwo['id']}", [
        'status_id' => $done->id,
    ])->assertOk();

    expect(Issue::query()->findOrFail($story['id'])->status_id)->toBe($done->id);

    $this->getJson("/api/v1/projects/{$project->id}/automation-rules")
        ->assertOk()
        ->assertJsonPath('data.0.id', $rule['id'])
        ->assertJsonPath('data.0.executions_count', 1);
});

it('imports and exports project issues cleanly via CSV and JSON', function () {
    $owner = User::factory()->create(['email' => 'lead@trellis.test']);
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'IMP');

    Sanctum::actingAs($owner);

    $csv = implode("\n", [
        'key,type,title,description,status,priority,assignee_email,story_points,parent_key,labels',
        'IMP-100,story,Billing Portal,Build billing UI,In Progress,high,lead@trellis.test,5,,"billing, frontend"',
        'IMP-101,subtask,Invoice PDF,Render PDF output,Backlog,medium,lead@trellis.test,2,IMP-100,billing',
    ]);

    $imported = $this->postJson("/api/v1/projects/{$project->id}/issues/import", [
        'format' => 'csv',
        'payload' => $csv,
    ])
        ->assertCreated()
        ->assertJsonPath('meta.imported_count', 2)
        ->assertJsonCount(0, 'meta.errors')
        ->json('data');

    expect($imported[1]['parent_id'])->toBe($imported[0]['id']);

    $this->getJson("/api/v1/projects/{$project->id}/issues/export?format=json")
        ->assertOk()
        ->assertJsonPath('meta.project_key', 'IMP')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('data.0.title', 'Billing Portal');

    $csvResponse = $this->get("/api/v1/projects/{$project->id}/issues/export?format=csv")
        ->assertOk();

    expect($csvResponse->headers->get('Content-Type'))->toContain('text/csv');
    expect($csvResponse->getContent())->toContain('Billing Portal');
});

it('dispatches signed outbound webhooks and test pings', function () {
    Http::fake([
        'https://hooks.example.test/*' => Http::response(['ok' => true], 200),
    ]);

    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'HOOK');

    Sanctum::actingAs($owner);

    $webhook = $this->postJson("/api/v1/projects/{$project->id}/webhooks", [
        'name' => 'Notifier',
        'url' => 'https://hooks.example.test/trellis',
        'secret' => 'top-secret-key',
        'events' => ['issue.created'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.has_secret', true)
        ->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Trigger webhook issue',
        'type' => 'task',
    ])->assertCreated();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://hooks.example.test/trellis'
            && $request->header('X-Trellis-Event') === ['issue.created']
            && str_starts_with((string) ($request->header('X-Trellis-Signature')[0] ?? ''), 'sha256=');
    });

    $this->postJson("/api/v1/projects/{$project->id}/webhooks/{$webhook['id']}/test")
        ->assertOk()
        ->assertJsonPath('meta.status', 200)
        ->assertJsonPath('data.last_status_code', 200);
});

it('links GitHub/GitLab PRs manually and via signed incoming webhooks with PR merge automation', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'GIT');
    $done = issueTestStatus($project, 'Done');

    Sanctum::actingAs($owner);

    $this->putJson("/api/v1/workspaces/{$workspace->id}/projects/{$project->id}", [
        'git_webhook_secret' => 'git-integration-secret',
    ])
        ->assertOk()
        ->assertJsonPath('data.has_git_webhook_secret', true);

    $this->postJson("/api/v1/projects/{$project->id}/automation-rules", [
        'name' => 'Done on PR merge',
        'trigger' => 'git_pr_merged',
        'actions' => ['target_category' => 'done'],
    ])->assertCreated();

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Fix OAuth redirect',
        'type' => 'bug',
    ])->assertCreated()->json('data');

    $manualLink = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/git-links", [
        'provider' => 'gitlab',
        'kind' => 'merge_request',
        'url' => 'https://gitlab.com/acme/app/-/merge_requests/18',
        'title' => 'MR !18: Draft OAuth fix',
        'status' => 'open',
    ])
        ->assertCreated()
        ->assertJsonPath('data.external_id', '18')
        ->json('data');

    $payload = json_encode([
        'action' => 'closed',
        'pull_request' => [
            'number' => 42,
            'title' => 'GIT-1 Fix OAuth callback handling',
            'html_url' => 'https://github.com/acme/app/pull/42',
            'state' => 'closed',
            'merged' => true,
            'head' => ['ref' => 'fix/git-1-oauth'],
            'user' => ['login' => 'alice-dev'],
        ],
    ], JSON_THROW_ON_ERROR);

    $signature = 'sha256='.hash_hmac('sha256', $payload, 'git-integration-secret');

    // Invalid signature is rejected.
    $this->postJson("/api/v1/integrations/git/{$project->id}", json_decode($payload, true), [
        'X-GitHub-Event' => 'pull_request',
        'X-Hub-Signature-256' => 'sha256=invalid',
    ])->assertForbidden();

    // Valid signed GitHub PR merge links PR and runs git_pr_merged automation -> Done.
    $this->call(
        'POST',
        "/api/v1/integrations/git/{$project->id}",
        [],
        [],
        [],
        [
            'HTTP_X-GitHub-Event' => 'pull_request',
            'HTTP_X-Hub-Signature-256' => $signature,
            'CONTENT_TYPE' => 'application/json',
        ],
        $payload,
    )
        ->assertOk()
        ->assertJsonPath('data.matched_issues', 1)
        ->assertJsonPath('data.linked_count', 1);

    $this->getJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertOk()
        ->assertJsonPath('data.status_id', $done->id)
        ->assertJsonCount(2, 'data.external_links');

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/git-links/{$manualLink['id']}")
        ->assertNoContent();
});
