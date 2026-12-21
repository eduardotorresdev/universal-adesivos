<?php

use App\Mail\AvisoCadastro;
use App\Models\Usuario;
use Illuminate\Support\Facades\Mail;

// Cadastro do lojista no site e a franja de cadastro (cadastro com aprovação antes do preço). Dados fictícios.

function formCadastroSite(array $overrides = []): array
{
    return array_merge([
        'nome_loja' => 'Moto Peças Horizonte',
        'cpf_cnpj' => '11.222.333/0001-81',
        'nome' => 'Carlos Andrade',
        'whatsapp' => '(99) 90000-0000',
        'cidade_id' => createEstadoCidade()['cidade']->id,
        'email' => 'carlos@example.test',
        'senha' => 'segredo123',
    ], $overrides);
}

it('cadastro no site: cria o pendente, entra logado e mostra o prazo de 1 dia útil com o e-mail', function () {
    $this->withoutVite();
    Mail::fake();

    $this->get('/cadastro')->assertOk()->assertSee('Cadastro de lojista')->assertSee('CPF/CNPJ');
    $this->post('/cadastro', formCadastroSite())->assertRedirect(route('cadastro.enviado'));

    $u = Usuario::where('email', 'carlos@example.test')->first();
    expect($u->aprovacao)->toBe('pendente')->and($u->Dados->nome_loja)->toBe('Moto Peças Horizonte');
    $this->assertAuthenticatedAs($u);
    Mail::assertSent(AvisoCadastro::class, fn ($m) => $m->tipo === 'recebido');

    $this->get('/cadastro/enviado')->assertOk()->assertSee('1 dia útil', false)->assertSee('carlos@example.test')->assertSee('Ver o catálogo');
    $this->get('/cadastro')->assertRedirect(route('home'));
});

it('cadastro no site: dígito verificador e e-mail repetido voltam ao formulário com o erro, sem criar conta', function () {
    $this->withoutVite();
    Mail::fake();

    $this->from('/cadastro')->post('/cadastro', formCadastroSite(['cpf_cnpj' => '11.222.333/0001-82']))
        ->assertRedirect('/cadastro')->assertSessionHasErrors('cpf_cnpj');
    createCliente(['email' => 'carlos@example.test']);
    $this->from('/cadastro')->post('/cadastro', formCadastroSite())->assertSessionHasErrors('email');

    expect(Usuario::where('email', 'carlos@example.test')->count())->toBe(1);
    $this->assertGuest();
});

it('franja: só com a trava ligada e para visitante; leva ao cadastro; o login oferece o cadastro', function () {
    $this->withoutVite();

    $this->get('/')->assertOk()->assertDontSee('franja-cadastro', false);
    $this->get('/login')->assertDontSee('Cadastre-se');

    config(['aprovacao.preco' => true]);
    $this->get('/')->assertOk()->assertSee('href="'.route('cadastro').'" class="franja-cadastro"', false)
        ->assertSee('Quero me cadastrar para receber promoções');
    $this->get('/login')->assertSee('Cadastre-se');
    $this->get('/cadastro')->assertDontSee('franja-cadastro', false);

    $this->actingAs(createCliente())->get('/')->assertOk()->assertDontSee('franja-cadastro', false);
});

it('limite de cadastro: cota própria por IP (não a dos testadores), 10 por minuto, com aviso no formulário', function () {
    $this->withoutVite();
    Mail::fake();

    for ($i = 0; $i < 10; $i++) {
        $this->from('/cadastro')->post('/cadastro', formCadastroSite(['cpf_cnpj' => '1']))->assertSessionHasErrors('cpf_cnpj');
    }
    $this->from('/cadastro')->post('/cadastro', formCadastroSite())->assertRedirect('/cadastro')
        ->assertSessionHasErrors(['email' => 'Muitas tentativas. Aguarde um minuto e tente novamente.']);
    $this->postJson('/api/cadastros', formCadastroSite())->assertStatus(429); // app e site dividem a cota
    $this->postJson('/api/testadores', ['email' => 'x@example.test'])->assertStatus(422); // testadores seguem livres
});
