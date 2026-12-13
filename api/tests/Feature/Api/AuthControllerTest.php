<?php

use App\Http\Controllers\Api\AuthController;
use App\Mail\EsqueciSenha;
use App\Models\UsuarioToken;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;

// ---------------------------------------------------------------------------
// POST /api/login
// ---------------------------------------------------------------------------

it('logs in an admin and returns token, refresh_token, user, and permissions', function () {
    $admin = createAdminUser(['senha' => 'secret123']);

    $this->postJson('/api/login', [
        'email' => $admin->email,
        'senha' => 'secret123',
        'lembrar_senha' => true,
    ])
        ->assertOk()
        ->assertJsonStructure(['token', 'refresh_token', 'user', 'permissions'])
        ->assertJsonPath('user.email', $admin->email);
});

it('does not issue a refresh token when lembrar_senha is false', function () {
    $admin = createAdminUser(['senha' => 'secret123']);

    $response = $this->postJson('/api/login', [
        'email' => $admin->email,
        'senha' => 'secret123',
        'lembrar_senha' => false,
    ])->assertOk();

    expect($response->json('refresh_token'))->toBeNull();
});

it('rejects login for a cliente (tipo_id=2)', function () {
    $cliente = createCliente(['senha' => 'secret123']);

    $this->postJson('/api/login', [
        'email' => $cliente->email,
        'senha' => 'secret123',
        'lembrar_senha' => false,
    ])->assertStatus(400);
});

it('rejects login with wrong password', function () {
    $admin = createAdminUser();

    $this->postJson('/api/login', [
        'email' => $admin->email,
        'senha' => 'wrong-password',
        'lembrar_senha' => false,
    ])->assertStatus(400);
});

it('validates login request fields', function () {
    $this->postJson('/api/login', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'senha', 'lembrar_senha']);
});

// ---------------------------------------------------------------------------
// POST /api/usuarios/senhas/recuperar
// ---------------------------------------------------------------------------

it('sends a password-reset email and creates a UsuarioToken', function () {
    Mail::fake();
    $admin = createAdminUser();

    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => $admin->email])
        ->assertOk();

    $this->assertDatabaseHas('usuario_tokens', ['usuario_id' => $admin->id, 'tipo' => 'recover']);
    Mail::assertSent(EsqueciSenha::class);
});

it('reuses a still-valid token on second recovery request', function () {
    Mail::fake();
    $admin = createAdminUser();

    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => $admin->email])->assertOk();
    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => $admin->email])->assertOk();

    $this->assertDatabaseCount('usuario_tokens', 1);
});

it('answers recovery for an unknown email like a known one, without sending mail', function () {
    Mail::fake();

    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => 'unknown@example.test'])
        ->assertOk()
        ->assertJsonPath('message', AuthController::MENSAGEM_RECUPERACAO);

    Mail::assertNothingSent();
});

it('does not send recovery mail for a cliente email on the admin route', function () {
    Mail::fake();
    $cliente = createCliente();

    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => $cliente->email])
        ->assertOk()
        ->assertJsonPath('message', AuthController::MENSAGEM_RECUPERACAO);

    Mail::assertNothingSent();
});

// ---------------------------------------------------------------------------
// PATCH /api/usuarios/senhas
// ---------------------------------------------------------------------------

it('updates password with a valid token', function () {
    $admin = createAdminUser();
    $token = UsuarioToken::create([
        'status_id' => 1,
        'tipo' => 'recover',
        'token' => 'valid-token-abc',
        'data_validade' => Carbon::now()->addHours(3),
        'usuario_id' => $admin->id,
    ]);

    $this->patchJson('/api/usuarios/senhas', [
        'token' => $token->token,
        'senha' => 'newpassword',
        'senha_confirmation' => 'newpassword',
    ])->assertOk();
});

it('returns 422 for expired or missing token', function () {
    $this->patchJson('/api/usuarios/senhas', [
        'token' => 'non-existent-token',
        'senha' => 'newpassword',
        'senha_confirmation' => 'newpassword',
    ])->assertStatus(422);
});

it('validates password update fields', function () {
    $this->patchJson('/api/usuarios/senhas', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['token', 'senha', 'senha_confirmation']);
});

// ---------------------------------------------------------------------------
// POST /api/refresh  (auth:sanctum — requires refresh token)
// ---------------------------------------------------------------------------

it('issues a new access token using a refresh token', function () {
    $admin = createAdminUser();
    $token = loginWithRefreshToken($admin);

    $this->withHeader('Authorization', "Bearer $token")
        ->postJson('/api/refresh')
        ->assertOk()
        ->assertJsonStructure(['token']);
});

it('returns 400 when refresh is called with an access token', function () {
    $admin = actingAsAdmin();

    $this->postJson('/api/refresh')
        ->assertStatus(400);
});

it('requires auth on refresh endpoint', function () {
    $this->postJson('/api/refresh')->assertUnauthorized();
});

// ---------------------------------------------------------------------------
// POST /api/logout  (auth:sanctum)
// ---------------------------------------------------------------------------

it('logout ends only the session of the current browser (#10)', function () {
    $admin = createAdminUser(['senha' => 'secret123']);
    $login = fn () => $this->postJson('/api/login', [
        'email' => $admin->email,
        'senha' => 'secret123',
        'lembrar_senha' => true,
    ])->assertOk()->json();

    $notebook = $login();
    $desktop = $login();

    $this->withToken($notebook['token'])->postJson('/api/logout')->assertOk();

    expect($admin->tokens()->count())->toBe(2);

    app('auth')->forgetGuards();
    $this->withToken($desktop['refresh_token'])->postJson('/api/refresh')->assertOk();
});

it('requires auth on logout endpoint', function () {
    $this->postJson('/api/logout')->assertUnauthorized();
});
