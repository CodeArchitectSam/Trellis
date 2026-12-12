<?php

use App\Enums\ProjectRole;
use App\Enums\WorkspaceRole;
use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueDeletedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('restricts issue deletion to admins only and emails all watchers when an issue is deleted', function () {
    Notification::fake();

    $admin = User::factory()->create(['name' => 'Alex', 'email' => 'alex@example.test']);
    $reporter = User::factory()->create(['name' => 'Sam', 'email' => 'sam@example.test']);
    $assignee = User::factory()->create(['name' => 'Taylor', 'email' => 'taylor@example.test']);
    $watcher = User::factory()->create(['name' => 'Jordan', 'email' => 'jordan@example.test']);
    $nonWatcher = User::factory()->create(['name' => 'Peer', 'email' => 'peer@example.test']);

    $workspace = issueTestWorkspace($admin);
    $project = issueTestProject($workspace, $admin, 'DEL');

    foreach ([$reporter, $assignee, $watcher, $nonWatcher] as $member) {
        $workspace->memberships()->create([
            'user_id' => $member->id,
            'role' => WorkspaceRole::Member,
        ]);
    }

    Sanctum::actingAs($reporter);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Remove stale config',
        'type' => 'task',
        'assignee_id' => $assignee->id,
    ])->assertCreated()->json('data');

    Sanctum::actingAs($watcher);
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers")
        ->assertOk();

    // Reporter (non-admin) cannot delete their own issue or bulk-delete it.
    Sanctum::actingAs($reporter);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertForbidden();

    $this->postJson("/api/v1/projects/{$project->id}/issues/bulk", [
        'action' => 'delete',
        'issue_ids' => [$issue['id']],
    ])->assertForbidden();

    $this->assertDatabaseHas('issues', ['id' => $issue['id']]);

    // Admin can delete the issue, and all watchers receive email + database notifications.
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertNoContent();

    $this->assertDatabaseMissing('issues', ['id' => $issue['id']]);

    Notification::assertSentTo(
        [$reporter, $assignee, $watcher],
        IssueDeletedNotification::class,
        function (IssueDeletedNotification $notification, array $channels) use ($reporter, $issue): bool {
            $mail = $notification->toMail($reporter);

            return in_array('mail', $channels, true)
                && in_array('database', $channels, true)
                && $notification->issueId === $issue['id']
                && str_contains((string) $mail->subject, 'Task deleted');
        },
    );

    Notification::assertNotSentTo($admin, IssueDeletedNotification::class);
    Notification::assertNotSentTo($nonWatcher, IssueDeletedNotification::class);
});

it('allows a project admin to delete issues within their project', function () {
    Notification::fake();

    $owner = User::factory()->create();
    $projectAdmin = User::factory()->create();
    $reporter = User::factory()->create();

    $workspace = issueTestWorkspace($owner);
    $project = issueTestProject($workspace, $owner, 'PAD');

    foreach ([$projectAdmin, $reporter] as $member) {
        $workspace->memberships()->create([
            'user_id' => $member->id,
            'role' => WorkspaceRole::Member,
        ]);
    }

    $project->projectMemberships()->create([
        'user_id' => $projectAdmin->id,
        'role' => ProjectRole::Admin,
    ]);

    Sanctum::actingAs($reporter);
    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Project admin removable task',
        'type' => 'task',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($projectAdmin);
    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}")
        ->assertNoContent();

    expect(Issue::query()->find($issue['id']))->toBeNull();

    Notification::assertSentTo($reporter, IssueDeletedNotification::class);
});
