<?php

use App\Enums\WorkspaceRole;
use App\Mail\WorkspaceInvitationMail;
use App\Models\User;
use App\Services\Projects\CreateProjectAction;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('allows authors to edit comments and authors or admins to delete them', function () {
    $owner = User::factory()->create();
    $author = User::factory()->create();
    $otherMember = User::factory()->create();

    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $workspace->memberships()->create(['user_id' => $author->id, 'role' => WorkspaceRole::Member]);
    $workspace->memberships()->create(['user_id' => $otherMember->id, 'role' => WorkspaceRole::Member]);

    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($author);

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Polish comments',
        'type' => 'task',
    ])->assertCreated()->json('data');

    $comment = $this->postJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments", [
        'body' => 'Initial body',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($otherMember);
    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}", [
        'body' => 'Hijacked',
    ])->assertForbidden();
    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}")
        ->assertForbidden();

    Sanctum::actingAs($author);
    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}", [
        'body' => 'Edited body',
    ])->assertOk()->assertJsonPath('data.body', 'Edited body');

    Sanctum::actingAs($owner);
    $this->deleteJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}/comments/{$comment['id']}")
        ->assertNoContent();

    $this->assertDatabaseMissing('issue_comments', ['id' => $comment['id']]);
});

it('deletes planned sprints while protecting active sprints', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);
    $project = app(CreateProjectAction::class)->execute($workspace, $owner, [
        'name' => 'Core',
        'key' => 'CORE',
    ]);

    Sanctum::actingAs($owner);

    $sprint = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 1',
    ])->assertCreated()->json('data');

    $issue = $this->postJson("/api/v1/projects/{$project->id}/issues", [
        'title' => 'Sprint item',
        'type' => 'task',
        'sprint_id' => $sprint['id'],
    ])->assertCreated()->json('data');

    $this->postJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}/start")
        ->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}/sprints/{$sprint['id']}")
        ->assertStatus(422)
        ->assertJsonValidationErrors('sprint');

    $planned = $this->postJson("/api/v1/projects/{$project->id}/sprints", [
        'name' => 'Sprint 2',
    ])->assertCreated()->json('data');

    $this->patchJson("/api/v1/projects/{$project->id}/issues/{$issue['id']}", [
        'sprint_id' => $planned['id'],
    ])->assertOk();

    $this->deleteJson("/api/v1/projects/{$project->id}/sprints/{$planned['id']}")
        ->assertNoContent();

    $this->assertDatabaseHas('issues', [
        'id' => $issue['id'],
        'sprint_id' => null,
    ]);
});

it('sends workspace invitation email, resets password, and deletes account via v1 api', function () {
    Mail::fake();

    $owner = User::factory()->create([
        'email' => 'owner@example.com',
        'password' => Hash::make('secret-pass'),
    ]);
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Acme']);

    Sanctum::actingAs($owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
        'email' => 'newperson@example.com',
        'role' => 'member',
    ])->assertCreated();

    Mail::assertSent(WorkspaceInvitationMail::class, fn (WorkspaceInvitationMail $mail) => $mail->hasTo('newperson@example.com'));

    $token = Password::createToken($owner);

    $this->postJson('/api/v1/reset-password', [
        'token' => $token,
        'email' => 'owner@example.com',
        'password' => 'updated-secret-pass',
        'password_confirmation' => 'updated-secret-pass',
    ])->assertOk();

    expect(Hash::check('updated-secret-pass', $owner->refresh()->password))->toBeTrue();

    $this->deleteJson('/api/v1/user', [
        'password' => 'wrong-pass',
    ])->assertStatus(422)->assertJsonValidationErrors('password');

    $this->deleteJson('/api/v1/user', [
        'password' => 'updated-secret-pass',
    ])->assertNoContent();

    $this->assertDatabaseMissing('users', ['id' => $owner->id]);
});
