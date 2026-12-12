<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('registers a user with a personal workspace and returns a Sanctum token', function () {
    $response = $this->postJson('/api/v1/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertCreated()
        ->assertJsonPath('user.name', 'Test User')
        ->assertJsonPath('user.email', 'test@example.com')
        ->assertJsonCount(1, 'user.workspaces')
        ->assertJsonPath('user.workspaces.0.current_user_role', 'admin');

    $token = $response->json('token');

    expect($token)->toBeString()->not->toBe('');

    $this->getJson('/api/v1/user', [
        'Authorization' => "Bearer {$token}",
    ])->assertOk()
        ->assertJsonPath('data.email', 'test@example.com');
});

it('logs in with valid credentials and rejects invalid ones', function () {
    $user = User::factory()->create([
        'email' => 'login@example.com',
    ]);

    $response = $this->postJson('/api/v1/login', [
        'email' => 'login@example.com',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('user.id', $user->id);

    expect($response->json('token'))->toBeString()->not->toBe('');

    $this->postJson('/api/v1/login', [
        'email' => 'login@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(422)->assertJsonValidationErrors('email');
});

it('returns the current user and revokes the current token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('spa')->plainTextToken;

    $this->getJson('/api/v1/user', [
        'Authorization' => "Bearer {$token}",
    ])->assertOk()->assertJsonPath('data.id', $user->id);

    $this->postJson('/api/v1/logout', [], [
        'Authorization' => "Bearer {$token}",
    ])->assertOk()->assertJsonPath('message', 'Logged out.');

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('requires authentication for the user and logout endpoints', function () {
    $this->getJson('/api/v1/user')->assertUnauthorized();
    $this->postJson('/api/v1/logout')->assertUnauthorized();
});
