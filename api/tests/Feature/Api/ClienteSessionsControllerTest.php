<?php

use App\Models\Usuario;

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

function loginNoAparelho(Usuario $cliente): array
{
    return test()->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'secret123',
    ])->assertOk()->json();
}

it('logout revokes only the tokens of the current device (#10)', function () {
    $cliente = createCliente(['senha' => 'secret123']);
    $celular = loginNoAparelho($cliente);
    $tablet = loginNoAparelho($cliente);

    $this->withHeader('Authorization', 'Bearer '.$celular['token'])
        ->deleteJson('/api/clientes/sessoes')
        ->assertOk();

    // Só o par do tablet sobra, e ele continua valendo.
    expect($cliente->tokens()->pluck('name')->sort()->values()->all())->toBe(['access', 'refresh']);

    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$tablet['refresh_token'])
        ->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertOk();
});

it('refresh on one device keeps the access token of the other devices', function () {
    $cliente = createCliente(['senha' => 'secret123']);
    $celular = loginNoAparelho($cliente);
    loginNoAparelho($cliente);

    $this->withHeader('Authorization', 'Bearer '.$celular['refresh_token'])
        ->postJson('/api/clientes/sessoes/atualizacoes')
        ->assertOk();

    // tablet: access+refresh; celular: refresh + access novo (o antigo saiu).
    expect($cliente->tokens()->where('name', 'access')->count())->toBe(2);
    expect($cliente->tokens()->count())->toBe(4);
});

it('logout with a pre-#10 token (no session mark) revokes only that token', function () {
    $cliente = createCliente(['senha' => 'secret123']);
    $legado = $cliente->createToken('access', ['*'], now()->addHours(2))->plainTextToken;
    loginNoAparelho($cliente);

    $this->withHeader('Authorization', "Bearer $legado")
        ->deleteJson('/api/clientes/sessoes')
        ->assertOk();

    expect($cliente->tokens()->count())->toBe(2);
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
