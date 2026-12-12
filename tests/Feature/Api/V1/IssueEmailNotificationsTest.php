<?php

use App\Enums\CustomFieldType;
use App\Models\CustomField;
use App\Models\Label;
use App\Models\User;
use App\Notifications\IssueAssignedNotification;
use App\Notifications\IssueMentionedNotification;
use App\Notifications\IssueUpdatedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('delivers mail notifications on assignment, associated task changes, and comment mentions', function () {
    Notification::fake();

    $reporter = User::factory()->create(['name' => 'Alex', 'email' => 'alex@example.test']);
    $assignee = User::factory()->create(['name' => 'Sam', 'email' => 'sam@example.test']);
    $watcher = User::factory()->create(['name' => 'Taylor', 'email' => 'taylor@example.test']);
    $mentioned = User::factory()->create(['name' => 'Jordan', 'email' => 'jordan@example.test']);
    $outsider = User::factory()->create(['name' => 'Unrelated', 'email' => 'outsider@example.test']);

    $workspace = issueTestWorkspace($reporter);
    $project = issueTestProject($workspace, $reporter, 'MAIL');

    foreach ([$assignee, $watcher, $mentioned, $outsider] as $member) {
        $workspace->memberships()->create([
            'user_id' => $member->id,
            'role' => 'member',
        ]);
    }

    $label = Label::create([
        'project_id' => $project->id,
        'name' => 'Hotfix',
        'color' => '#ef4444',
    ]);

    $phaseField = CustomField::create([
        'project_id' => $project->id,
        'name' => 'Environment',
        'key' => 'environment',
        'field_type' => CustomFieldType::Text,
        'is_required' => false,
        'position' => 1,
    ]);

    Sanctum::actingAs($reporter);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Fix email gateway',
        'type' => 'task',
        'assignee_id' => $assignee->id,
    ])->assertCreated()->json('data');

    Notification::assertSentTo(
        $assignee,
        IssueAssignedNotification::class,
        function (IssueAssignedNotification $notification, array $channels) use ($assignee): bool {
            $mail = $notification->toMail($assignee);

            return in_array('mail', $channels, true)
                && in_array('database', $channels, true)
                && str_contains((string) $mail->subject, 'Assigned to you');
        },
    );

    Sanctum::actingAs($watcher);
    $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/watchers")
        ->assertOk();

    // Update a field previously ignored (title) and verify associated users get mail, outsider does not.
    Sanctum::actingAs($assignee);
    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'title' => 'Fix SMTP email gateway',
        'label_ids' => [$label->id],
    ])->assertOk();

    Notification::assertSentTo(
        [$reporter, $watcher],
        IssueUpdatedNotification::class,
        function (IssueUpdatedNotification $notification, array $channels) use ($reporter): bool {
            $mail = $notification->toMail($reporter);

            return in_array('mail', $channels, true)
                && str_contains((string) $mail->subject, 'Task updated');
        },
    );
    Notification::assertNotSentTo($outsider, IssueUpdatedNotification::class);

    // Standalone custom field change notifies associated users.
    $this->putJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/custom-field-values/{$phaseField->id}", [
        'value' => 'Production',
    ])->assertOk();

    Notification::assertSentTo($reporter, IssueUpdatedNotification::class);

    // Mentioning a teammate in a new comment notifies via mail.
    $comment = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => "Hi @[{$mentioned->name}](user:{$mentioned->id}), please review.",
    ])->assertCreated()->json('data');

    Notification::assertSentTo(
        $mentioned,
        IssueMentionedNotification::class,
        function (IssueMentionedNotification $notification, array $channels) use ($mentioned): bool {
            $mail = $notification->toMail($mentioned);

            return in_array('mail', $channels, true)
                && str_contains((string) $mail->subject, 'mentioned you');
        },
    );

    // Editing a comment to mention someone new also sends mention mail.
    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}", [
        'body' => "Hi @[{$mentioned->name}](user:{$mentioned->id}) and @[{$outsider->name}](user:{$outsider->id}), check now.",
    ])->assertOk();

    Notification::assertSentTo($outsider, IssueMentionedNotification::class);
});
