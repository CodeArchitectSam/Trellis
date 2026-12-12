<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

it('serves the SPA shell for the auth entry points', function (string $path) {
    $this->get($path)
        ->assertOk()
        ->assertViewIs('spa');
})->with(['/', '/login', '/register', '/setup', '/account', '/auth/forgot-password', '/auth/reset-password']);
