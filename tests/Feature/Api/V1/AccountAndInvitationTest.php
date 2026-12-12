<?php

use App\Models\User;
use App\Services\Workspaces\CreateWorkspaceAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('updates the authenticated user profile and password via the v1 api', function () {
    $user = User::factory()->create([
        'name' => 'Original Name',
        'email' => 'original@example.com',
        'password' => Hash::make('old-password'),
    ]);

    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/user', [
        'name' => 'Updated Name',
        'email' => 'updated@example.com',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Updated Name')
        ->assertJsonPath('data.email', 'updated@example.com');

    $this->putJson('/api/v1/user/password', [
        'current_password' => 'wrong-password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertStatus(422)->assertJsonValidationErrors('current_password');

    $this->putJson('/api/v1/user/password', [
        'current_password' => 'old-password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertOk()->assertJsonPath('message', 'Password updated.');

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
});

it('adds existing users or creates pending invitations that auto-accept on registration', function () {
    $owner = User::factory()->create();
    $existingUser = User::factory()->create(['email' => 'existing@example.com']);
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Engineering']);

    Sanctum::actingAs($owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
        'email' => 'existing@example.com',
        'role' => 'member',
    ])->assertCreated()
        ->assertJsonPath('kind', 'member')
        ->assertJsonPath('data.user.id', $existingUser->id);

    $invite = $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
        'email' => 'future@example.com',
        'role' => 'admin',
    ])->assertCreated()
        ->assertJsonPath('kind', 'invitation')
        ->assertJsonPath('data.email', 'future@example.com')
        ->json('data');

    $this->getJson("/api/v1/workspaces/{$workspace->id}/invitations")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $invite['id']);

    $registerResponse = $this->postJson('/api/v1/register', [
        'name' => 'Future Member',
        'email' => 'future@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertCreated();

    expect($registerResponse->json('user.workspaces'))
        ->toHaveCount(2);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/invitations")
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('allows workspace admins to revoke pending invitations', function () {
    $owner = User::factory()->create();
    $workspace = app(CreateWorkspaceAction::class)->execute($owner, ['name' => 'Design']);

    Sanctum::actingAs($owner);

    $inviteId = $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", [
        'email' => 'revoke@example.com',
        'role' => 'member',
    ])->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$inviteId}")
        ->assertNoContent();

    $this->assertDatabaseMissing('workspace_invitations', ['id' => $inviteId]);
});
