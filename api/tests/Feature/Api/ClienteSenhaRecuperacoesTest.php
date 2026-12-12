<?php

use App\Actions\RecuperarSenha;
use App\Mail\EsqueciSenha;
use Illuminate\Support\Facades\Mail;

// "Esqueci a senha" do app (POST /api/clientes/senhas/recuperacoes): mesma regra do site,
// link para a página web /recuperar-conta e resposta igual exista ou não a conta (#160).

beforeEach(fn () => Mail::fake());

function pedirRecuperacao($test, string $email)
{
    return $test->postJson('/api/clientes/senhas/recuperacoes', ['email' => $email]);
}

it('Cliente existente recebe o link da página web do site', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);

    pedirRecuperacao($this, ' Maria@Example.test ')->assertOk()->assertExactJson(['message' => RecuperarSenha::MENSAGEM]);

    $this->assertDatabaseHas('usuario_tokens', ['usuario_id' => $cliente->id, 'tipo' => 'recover']);
    Mail::assertSent(EsqueciSenha::class, fn ($mail) => $mail->hasTo('maria@example.test')
        && str_contains($mail->url, '/recuperar-conta?token=') && ! str_contains($mail->url, '/admin/'));
});

it('e-mail sem conta: mesma resposta, nada enviado', function () {
    pedirRecuperacao($this, 'ninguem@example.test')->assertOk()->assertExactJson(['message' => RecuperarSenha::MENSAGEM]);

    Mail::assertNothingSent();
});

it('admin não recebe pelo endpoint de Cliente', function () {
    $admin = createAdminUser();

    pedirRecuperacao($this, $admin->email)->assertOk()->assertExactJson(['message' => RecuperarSenha::MENSAGEM]);

    Mail::assertNothingSent();
});

it('pedir de novo reaproveita o token ainda válido', function () {
    $cliente = createCliente();

    pedirRecuperacao($this, $cliente->email)->assertOk();
    pedirRecuperacao($this, $cliente->email)->assertOk();

    $this->assertDatabaseCount('usuario_tokens', 1);
    Mail::assertSent(EsqueciSenha::class, 2);
    expect(Mail::sent(EsqueciSenha::class)->pluck('url')->unique())->toHaveCount(1);
});

it('valida o e-mail sem revelar conta', function () {
    $this->postJson('/api/clientes/senhas/recuperacoes', [])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    $this->postJson('/api/clientes/senhas/recuperacoes', ['email' => 'nao-e-email'])->assertUnprocessable();
});

it('respeita o limite recuperacao-senha', function () {
    foreach (range(1, 20) as $_) {
        $ultima = pedirRecuperacao($this, 'ninguem@example.test');
        if ($ultima->status() === 429) {
            break;
        }
    }

    expect($ultima->status())->toBe(429);
});

it('só manda o e-mail depois da resposta (o tempo não revela se a conta existe)', function () {
    $cliente = createCliente();

    app(RecuperarSenha::class)->executar($cliente->email, \App\Models\Usuario::TIPO_CLIENTE);

    Mail::assertNothingSent();
    $this->assertDatabaseCount('usuario_tokens', 0);

    app()->terminate();

    Mail::assertSent(EsqueciSenha::class, fn ($mail) => $mail->hasTo($cliente->email));
});

it('falha no envio depois da resposta é reportada, não estoura', function () {
    $cliente = createCliente();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP fora'));
    $reportadas = [];
    app(\Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function (RuntimeException $e) use (&$reportadas) {
        $reportadas[] = $e->getMessage();
    });

    pedirRecuperacao($this, $cliente->email)->assertOk();

    expect($reportadas)->toContain('SMTP fora');
});
