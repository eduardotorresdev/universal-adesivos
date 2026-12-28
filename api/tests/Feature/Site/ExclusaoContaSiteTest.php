<?php

use App\Actions\ExcluirConta;
use App\Mail\ExclusaoConta;
use App\Models\Preferencia;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

// #154 — página pública de exclusão de conta (exigida pela Google Play) e exclusão
// pelo próprio Cliente em "Meus dados" no site, com a mesma rotina do app.

beforeEach(function () {
    Mail::fake();
});

it('serve a página pública de exclusão de conta sem login', function () {
    config(['empresa.dpo_email' => 'dpo@universaladesivos.com.br']);

    $this->withoutVite()
        ->get('/exclusao-de-conta')
        ->assertOk()
        ->assertSee('Exclusão de conta')
        ->assertSee('Universal Adesivos')
        ->assertSee('Minha conta')
        ->assertSee(route('meus-dados'), false)
        ->assertSee(route('esqueci-senha'), false)
        ->assertSee('dpo@universaladesivos.com.br')
        ->assertSee('O que é apagado')
        ->assertSee('O que é mantido')
        ->assertDontSee('Sua conta foi excluída');
});

it('mostra a opção de excluir a conta em Meus dados', function () {
    $this->actingAs(createCliente())
        ->withoutVite()
        ->get('/meus-dados')
        ->assertOk()
        ->assertSee('Excluir minha conta')
        ->assertSee('name="confirmacao"', false)
        ->assertSee(route('exclusao-de-conta'), false);
});

it('exige login para excluir a conta', function () {
    $this->delete('/meus-dados', ['confirmacao' => 'EXCLUIR'])->assertRedirect(route('login'));
});

it('não exclui sem digitar EXCLUIR', function (?string $confirmacao) {
    $cliente = createCliente();

    $this->actingAs($cliente)
        ->from('/meus-dados')
        ->delete('/meus-dados', ['confirmacao' => $confirmacao])
        ->assertRedirect('/meus-dados')
        ->assertSessionHasErrors('confirmacao');

    expect($cliente->fresh())->not->toBeNull();
    $this->assertAuthenticatedAs($cliente);
    Mail::assertNothingSent();
})->with([null, '', 'excluir', 'EXCLUIR CONTA']);

it('mostra o erro de confirmação em Meus dados', function () {
    $cliente = createCliente();

    $this->actingAs($cliente)
        ->withoutVite()
        ->from('/meus-dados')
        ->followingRedirects()
        ->delete('/meus-dados', ['confirmacao' => 'nao'])
        ->assertOk()
        ->assertSee('Digite EXCLUIR para confirmar a exclusão da conta');
});

it('exclui a conta com o mesmo efeito do app, encerra a sessão e confirma', function () {
    $cliente = createCliente(['nome' => 'Maria da Silva', 'email' => 'maria@example.test']);

    $this->actingAs($cliente)
        ->delete('/meus-dados', ['confirmacao' => 'EXCLUIR'])
        ->assertRedirect(route('exclusao-de-conta'))
        ->assertSessionHas('conta_excluida', true);

    $this->assertGuest();

    $usuario = Usuario::withTrashed()->find($cliente->id);
    expect($usuario->trashed())->toBeTrue()
        ->and($usuario->nome)->toBe(ExcluirConta::NOME_ANONIMO)
        ->and($usuario->email)->toBeNull()
        ->and(DB::table('usuario_dados')->where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(DB::table('usuario_enderecos')->where('usuario_id', $cliente->id)->count())->toBe(0);

    Mail::assertSent(ExclusaoConta::class, fn ($mail) => $mail->hasTo('maria@example.test'));

    $this->withoutVite()
        ->get(route('exclusao-de-conta'))
        ->assertOk()
        ->assertSee('Sua conta foi excluída');
});

it('apaga as preferências e o motivo de recusa', function () {
    $cliente = createCliente();
    $cliente->forceFill(['aprovacao' => Usuario::APROVACAO_RECUSADO, 'aprovacao_motivo' => 'Documento de Maria não confere'])->save();
    Preferencia::create(['usuario_id' => $cliente->id, 'dispositivo_id' => 'aparelho-1', 'categoria_ids' => [], 'interesses' => [], 'optin_whatsapp' => true, 'origem' => 'onboarding']);

    app(ExcluirConta::class)->executar($cliente);

    expect(Preferencia::where('usuario_id', $cliente->id)->count())->toBe(0)
        ->and(Usuario::withTrashed()->find($cliente->id)->aprovacao_motivo)->toBeNull();
});

it('não deixa entrar de novo com o e-mail e a senha antigos', function () {
    $cliente = createCliente(['email' => 'maria@example.test']);

    $this->actingAs($cliente)->delete('/meus-dados', ['confirmacao' => 'EXCLUIR']);

    $this->post('/login', ['email' => 'maria@example.test', 'senha' => 'secret123'])
        ->assertRedirect(route('login'));
    $this->assertGuest();
});
