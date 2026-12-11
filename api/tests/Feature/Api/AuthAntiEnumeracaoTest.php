<?php

use App\Http\Controllers\Site\AuthController;
use App\Mail\EsqueciSenha;
use Illuminate\Support\Facades\Mail;

/**
 * #160 — login e recuperação de senha não revelam se o e-mail tem conta
 * (anti-enumeração) e têm limite de tentativas por IP+e-mail.
 */

// ---------------------------------------------------------------------------
// Login do app: POST /api/clientes/sessoes
// ---------------------------------------------------------------------------

it('app: e-mail inexistente e senha errada têm a mesma resposta', function () {
    $cliente = createCliente();

    $inexistente = $this->postJson('/api/clientes/sessoes', [
        'email' => 'ninguem@example.test',
        'senha' => 'secret123',
    ]);
    $senhaErrada = $this->postJson('/api/clientes/sessoes', [
        'email' => $cliente->email,
        'senha' => 'senha-errada',
    ]);

    $inexistente->assertStatus(400)->assertExactJson(['message' => 'E-mail ou senha inválidos']);
    $senhaErrada->assertStatus(400)->assertExactJson(['message' => 'E-mail ou senha inválidos']);
});

it('app: login válido continua funcionando, com e-mail em caixa/espaços diferentes', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);

    $this->postJson('/api/clientes/sessoes', [
        'email' => '  Maria@Example.test ',
        'senha' => 'secret123',
    ])->assertOk()->assertJsonPath('user.id', $cliente->id);
});

it('app: a 11ª tentativa no minuto recebe 429', function () {
    $cliente = createCliente();

    foreach (range(1, 10) as $_) {
        $this->postJson('/api/clientes/sessoes', ['email' => $cliente->email, 'senha' => 'senha-errada'])
            ->assertStatus(400);
    }

    $this->postJson('/api/clientes/sessoes', ['email' => $cliente->email, 'senha' => 'secret123'])
        ->assertStatus(429)
        ->assertJsonPath('message', 'Muitas tentativas. Aguarde um minuto e tente novamente.');

    // O limite é por IP+e-mail: outro e-mail no mesmo IP segue liberado.
    $outro = createCliente();
    $this->postJson('/api/clientes/sessoes', ['email' => $outro->email, 'senha' => 'secret123'])
        ->assertOk();
});

it('painel: a 11ª tentativa de login no minuto recebe 429', function () {
    $admin = createAdminUser();

    foreach (range(1, 10) as $_) {
        $this->postJson('/api/login', ['email' => $admin->email, 'senha' => 'errada', 'lembrar_senha' => false]);
    }

    $this->postJson('/api/login', ['email' => $admin->email, 'senha' => 'secret123', 'lembrar_senha' => false])
        ->assertStatus(429);
});

// ---------------------------------------------------------------------------
// Login do site: POST /login
// ---------------------------------------------------------------------------

it('site: e-mail inexistente e senha errada têm a mesma resposta', function () {
    $cliente = createCliente();

    $this->from('/login')->post('/login', ['email' => 'ninguem@example.test', 'senha' => 'secret123'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => 'E-mail ou senha inválidos'])
        ->assertSessionDoesntHaveErrors('email');

    $this->from('/login')->post('/login', ['email' => $cliente->email, 'senha' => 'senha-errada'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => 'E-mail ou senha inválidos'])
        ->assertSessionDoesntHaveErrors('email');

    $this->assertGuest();
});

it('site: login válido continua funcionando', function () {
    $cliente = createCliente();

    $this->post('/login', ['email' => strtoupper($cliente->email), 'senha' => 'secret123'])
        ->assertRedirect(route('area-do-cliente'));

    $this->assertAuthenticatedAs($cliente);
});

it('site: a 11ª tentativa no minuto é bloqueada', function () {
    $cliente = createCliente();

    foreach (range(1, 10) as $_) {
        $this->from('/login')->post('/login', ['email' => $cliente->email, 'senha' => 'senha-errada']);
    }

    $this->from('/login')->post('/login', ['email' => $cliente->email, 'senha' => 'secret123'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => 'Muitas tentativas. Aguarde um minuto e tente novamente.']);

    $this->assertGuest();
});

// ---------------------------------------------------------------------------
// Recuperação de senha do site: POST /recuperar-conta
// ---------------------------------------------------------------------------

it('site: recuperação responde igual para e-mail existente e inexistente, só envia no existente', function () {
    Mail::fake();
    $cliente = createCliente();

    $this->post('/recuperar-conta', ['email' => 'ninguem@example.test'])
        ->assertRedirect(route('login'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('notification.message', AuthController::MENSAGEM_RECUPERACAO);
    Mail::assertNothingSent();

    $this->post('/recuperar-conta', ['email' => $cliente->email])
        ->assertRedirect(route('login'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('notification.message', AuthController::MENSAGEM_RECUPERACAO);
    Mail::assertSent(EsqueciSenha::class, fn ($mail) => $mail->hasTo($cliente->email));
});

it('site: recuperação é limitada a 5 pedidos por minuto', function () {
    Mail::fake();
    $cliente = createCliente();

    foreach (range(1, 5) as $_) {
        $this->post('/recuperar-conta', ['email' => $cliente->email])->assertSessionHasNoErrors();
    }

    $this->from('/esqueci-a-senha')->post('/recuperar-conta', ['email' => $cliente->email])
        ->assertRedirect('/esqueci-a-senha')
        ->assertSessionHasErrors('email');

    Mail::assertSent(EsqueciSenha::class, 5);
});

it('painel: recuperação é limitada a 5 pedidos por minuto', function () {
    Mail::fake();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/usuarios/senhas/recuperar', ['email' => 'ninguem@example.test'])->assertOk();
    }

    $this->postJson('/api/usuarios/senhas/recuperar', ['email' => 'ninguem@example.test'])
        ->assertStatus(429);
});
