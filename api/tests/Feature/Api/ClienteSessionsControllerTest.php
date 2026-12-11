<?php

it('logs in a cliente and returns access token, refresh token, and user data', function () {
    $cliente = createCliente(['senha' => 'secret123']);

    $this->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'secret123',
    ])->assertOk()
        ->assertJsonStructure(['token', 'refresh_token', 'user'])
        ->assertJsonPath('user.email', $cliente->email);
});

it('returns 400 when an admin user tries to login via cliente route', function () {
    $admin = createAdminUser(['senha' => 'secret123']);

    $this->postJson('/api/clientes/sessoes', [
        'email' => $admin->email,
        'senha' => 'secret123',
    ])->assertStatus(400);
});

it('returns 400 with wrong password', function () {
    $cliente = createCliente();

    $this->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'wrong-password',
    ])->assertStatus(400);
});

it('validates required fields', function () {
    // email missing
    $this->postJson('/api/clientes/sessoes', ['senha' => 'secret123'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    // senha too short (min:8)
    $cliente = createCliente();
    $this->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'short',
    ])->assertStatus(422)->assertJsonValidationErrors(['senha']);
});

it('issues a new access token when called with a refresh token', function () {
    $cliente = createCliente();
    $token = loginWithRefreshToken($cliente);

    $this->withHeader('Authorization', "Bearer $token")
        ->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('refreshes 3h after login and slides the refresh token window', function () {
    $cliente = createCliente();
    $token = loginWithRefreshToken($cliente);

    $this->travel(3)->hours();

    $this->withHeader('Authorization', "Bearer $token")
        ->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertOk();

    $refresh = $cliente->tokens()->where('name', 'refresh')->first();
    expect($refresh->expires_at->greaterThan(now()->addHours(8759)))->toBeTrue();
});

it('returns 400 when refresh is called with an access token', function () {
    actingAsCliente();

    $this->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertStatus(400);
});

it('requires auth on refresh endpoint', function () {
    $this->postJson('/api/clientes/sessoes/atualizacoes')->assertUnauthorized();
});

it('destroys session and deletes all tokens', function () {
    $cliente = actingAsCliente();

    $this->deleteJson('/api/clientes/sessoes')->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('requires auth on destroy endpoint', function () {
    $this->deleteJson('/api/clientes/sessoes')->assertUnauthorized();
});

it('keeps the cliente logged in after 30 days without opening the app', function () {
    $cliente = createCliente(['senha' => 'secret123']);

    $login = $this->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'secret123',
    ])->assertOk();

    $refresh = $cliente->tokens()->where('name', 'refresh')->first();
    expect($refresh->expires_at->greaterThan(now()->addHours(8759)))->toBeTrue();

    $this->travel(30)->days();

    $this->withHeader('Authorization', 'Bearer '.$login->json('refresh_token'))
        ->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertOk();
});
