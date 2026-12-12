<?php

use App\Models\User;
use App\Notifications\IssueCommentedNotification;
use App\Notifications\IssueUpdatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('auto-watches reporter and assignee, manages watchers, and notifies watchers on updates and comments', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'COLL');

    $watcher = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $watcher->id,
        'role' => 'member',
    ]);

    $peer = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $peer->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Coordinate API rollout',
        'type' => 'story',
    ])
        ->assertCreated()
        ->assertJsonPath('data.watchers_count', 1)
        ->assertJsonPath('data.is_watching', true)
        ->json('data');

    Sanctum::actingAs($watcher);

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers")
        ->assertOk()
        ->assertJsonPath('meta.watchers_count', 2)
        ->assertJsonPath('meta.is_watching', true);

    Sanctum::actingAs($peer);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers/{$watcher->id}")
        ->assertForbidden();

    $done = issueTestStatus($project, 'Done');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'status_id' => $done->id,
    ])->assertOk();

    Notification::assertSentTo($owner, IssueUpdatedNotification::class);
    Notification::assertSentTo($watcher, IssueUpdatedNotification::class);
    Notification::assertNotSentTo($peer, IssueUpdatedNotification::class);

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Deployment checklist looks ready.',
    ])->assertCreated();

    Notification::assertSentTo($watcher, IssueCommentedNotification::class);

    Sanctum::actingAs($watcher);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers/{$watcher->id}")
        ->assertOk()
        ->assertJsonPath('meta.watchers_count', 1)
        ->assertJsonPath('meta.is_watching', false);
});

it('supports threaded comment replies and toggles emoji reactions', function () {
    $owner = User::factory()->create();
    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'CHAT');

    $teammate = User::factory()->create();
    $workspace->memberships()->create([
        'user_id' => $teammate->id,
        'role' => 'member',
    ]);

    Sanctum::actingAs($owner);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Review caching approach',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $parentComment = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Should we use Redis tags here?',
    ])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', null)
        ->json('data');

    Sanctum::actingAs($teammate);

    $reply = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Yes, Redis tags keep invalidation simple.',
        'parent_id' => $parentComment['id'],
    ])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', $parentComment['id'])
        ->json('data');

    // Replying to a reply (depth > 1) is rejected.
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Nested second level',
        'parent_id' => $reply['id'],
    ])->assertUnprocessable();

    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$parentComment['id']}/reactions", [
        'emoji' => '👍',
    ])
        ->assertOk()
        ->assertJsonPath('data.reactions.0.emoji', '👍')
        ->assertJsonPath('data.reactions.0.count', 1)
        ->assertJsonPath('data.reactions.0.reacted', true);

    // Toggling the same reaction removes it cleanly.
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$parentComment['id']}/reactions", [
        'emoji' => '👍',
    ])
        ->assertOk()
        ->assertJsonCount(0, 'data.reactions');

    // Rejects unsupported reaction emojis.
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$parentComment['id']}/reactions", [
        'emoji' => 'invalid',
    ])->assertUnprocessable();
});
