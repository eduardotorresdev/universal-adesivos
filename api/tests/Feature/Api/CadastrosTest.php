<?php

use App\Mail\AvisoCadastro;
use App\Models\DeviceToken;
use App\Models\Usuario;
use App\Services\Campanha\ExpoPush;
use Illuminate\Support\Facades\Mail;

// Autocadastro do lojista e a fila de aprovação do painel (dados fictícios).

function payloadCadastro(array $overrides = []): array
{
    return array_merge([
        'nome_loja' => 'Moto Peças Horizonte',
        'cpf_cnpj' => '11.222.333/0001-81',
        'nome' => 'Carlos Andrade',
        'whatsapp' => '(99) 90000-0000',
        'cidade_id' => createEstadoCidade()['cidade']->id,
        'email' => 'Carlos@Example.test ',
        'senha' => 'segredo123',
    ], $overrides);
}

it('cadastro cria o lojista pendente, já logado, e avisa o lojista e a equipe', function () {
    Mail::fake();
    createAdminRecipient();

    $r = $this->postJson('/api/cadastros', payloadCadastro())->assertCreated()
        ->assertJsonPath('user.aprovacao', 'pendente')
        ->assertJsonPath('user.dados.nome_loja', 'Moto Peças Horizonte');
    expect($r->json('token'))->not->toBeEmpty()->and($r->json('refresh_token'))->not->toBeEmpty();

    $u = Usuario::where('email', 'carlos@example.test')->first();
    expect($u->aprovacao)->toBe('pendente')
        ->and($u->tipo_id)->toBe(Usuario::TIPO_CLIENTE)
        ->and($u->Dados->tipo_pessoa)->toBe(2)
        ->and($u->Dados->cpf_cnpj)->toBe('11.222.333/0001-81');

    Mail::assertSent(AvisoCadastro::class, fn ($m) => $m->tipo === 'recebido' && $m->hasTo('carlos@example.test'));
    Mail::assertSent(AvisoCadastro::class, fn ($m) => $m->tipo === 'novo' && count($m->bcc) === 1);
});

it('CPF/CNPJ: o tipo sai da quantidade de dígitos e o dígito verificador é conferido no servidor', function () {
    Mail::fake();
    $this->postJson('/api/cadastros', payloadCadastro(['cpf_cnpj' => '11.222.333/0001-82']))->assertStatus(422)->assertJsonValidationErrors('cpf_cnpj');
    $this->postJson('/api/cadastros', payloadCadastro(['cpf_cnpj' => '111.111.111-11']))->assertStatus(422)->assertJsonValidationErrors('cpf_cnpj');
    $this->postJson('/api/cadastros', payloadCadastro(['cpf_cnpj' => '123456']))->assertStatus(422)->assertJsonValidationErrors('cpf_cnpj');

    $this->postJson('/api/cadastros', payloadCadastro(['cpf_cnpj' => '52998224725']))->assertCreated();
    $dados = Usuario::where('email', 'carlos@example.test')->first()->Dados;
    expect($dados->tipo_pessoa)->toBe(1)->and($dados->cpf_cnpj)->toBe('529.982.247-25');
});

it('cadastro recusa e-mail já usado e campos faltando', function () {
    Mail::fake();
    createCliente(['email' => 'carlos@example.test']);
    $this->postJson('/api/cadastros', payloadCadastro())->assertStatus(422)->assertJsonValidationErrors('email');
    $this->postJson('/api/cadastros', [])->assertStatus(422)
        ->assertJsonValidationErrors(['nome_loja', 'cpf_cnpj', 'nome', 'whatsapp', 'cidade_id', 'email', 'senha']);
});

it('fila do painel: só admin; pendentes com loja, documento, cidade, WhatsApp e data; contador', function () {
    Mail::fake();
    $this->postJson('/api/cadastros', payloadCadastro())->assertCreated();
    createCliente()->forceFill(['aprovacao' => 'aprovado'])->save();

    actingAsCliente();
    $this->getJson('/api/cadastros')->assertForbidden();

    actingAsAdmin();
    $r = $this->getJson('/api/cadastros')->assertOk()->assertJsonPath('meta.pendentes', 2); // o createCliente de cima nasce pendente
    $carlos = collect($r->json('data'))->firstWhere('email', 'carlos@example.test');
    expect($carlos)->toMatchArray([
        'loja' => 'Moto Peças Horizonte', 'nome' => 'Carlos Andrade', 'documento' => '11.222.333/0001-81',
        'whatsapp' => '(99) 90000-0000', 'whatsapp_link' => 'https://wa.me/5599900000000',
    ])->and($carlos['cidade'])->toContain('/')->and($carlos['created_at'])->not->toBeNull();
    expect($this->getJson('/api/cadastros?aprovacao=recusado')->json('data'))->toBe([]);
    $this->getJson('/api/cadastros?contagem=1')->assertOk()->assertJsonPath('meta.pendentes', 2)->assertJsonCount(0, 'data');
});

it('aprovar: e-mail e push uma vez só; recusar com motivo; recusado pode ser aprovado depois', function () {
    Mail::fake();
    $this->postJson('/api/cadastros', payloadCadastro())->assertCreated();
    $u = Usuario::where('email', 'carlos@example.test')->first();
    DeviceToken::create(['usuario_id' => $u->id, 'token' => 'ExponentPushToken[ficticio]', 'plataforma' => 'android']);
    $expo = Mockery::mock(ExpoPush::class);
    $expo->shouldReceive('enviar')->once()->withArgs(fn ($m) => $m[0]['to'] === 'ExponentPushToken[ficticio]' && $m[0]['title'] === 'Seu cadastro foi aprovado!')->andReturn([]);
    app()->instance(ExpoPush::class, $expo);
    actingAsAdmin();

    $this->postJson("/api/clientes/{$u->id}/recusas", ['motivo' => 'vendemos só para lojas com CNPJ'])->assertOk()->assertJsonPath('aprovacao', 'recusado');
    expect($u->fresh()->aprovacao_motivo)->toBe('vendemos só para lojas com CNPJ');
    $this->postJson("/api/clientes/{$u->id}/recusas", ['motivo' => 'vendemos só para lojas com CNPJ'])->assertOk(); // clique duplo
    Mail::assertSent(AvisoCadastro::class, fn ($m) => $m->tipo === 'recusado', 1);
    expect(collect($this->getJson('/api/cadastros?aprovacao=recusado')->json('data'))->pluck('motivo')->all())->toBe(['vendemos só para lojas com CNPJ']);

    $this->postJson("/api/clientes/{$u->id}/aprovacoes")->assertOk()->assertJsonPath('aprovacao', 'aprovado');
    $this->postJson("/api/clientes/{$u->id}/aprovacoes")->assertOk(); // repetir não reenvia
    expect($u->fresh()->aprovacao_motivo)->toBeNull();
    Mail::assertSent(AvisoCadastro::class, fn ($m) => $m->tipo === 'aprovado', 1);

    $admin = createAdminUser();
    $this->postJson("/api/clientes/{$admin->id}/aprovacoes")->assertNotFound(); // só cliente
});

it('com a trava ligada, o lojista recém-cadastrado não vê preço até ser aprovado', function () {
    Mail::fake();
    config(['aprovacao.preco' => true]);
    $produto = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 77.7, 'quantidade' => 1]]])['produto'];
    $token = $this->postJson('/api/cadastros', payloadCadastro())->assertCreated()->json('token');

    $this->withToken($token)->getJson("/api/produtos/{$produto->id}")->assertOk()->assertDontSee('77.7');

    Usuario::where('email', 'carlos@example.test')->update(['aprovacao' => 'aprovado']);
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson("/api/produtos/{$produto->id}")->assertOk()->assertSee('77.7');
});

it('os quatro e-mails têm o texto do desenho (loja, prazo, documento, motivo e WhatsApp)', function () {
    $u = createCliente(['nome' => 'Paulo Fictício']);
    $u->Dados->update(['nome_loja' => 'Loja do Paulo', 'cpf_cnpj' => '11.222.333/0001-81', 'whatsapp' => '(99) 90000-0000']);
    $u->forceFill(['aprovacao_motivo' => 'vendemos só para lojas com CNPJ'])->save();
    $u = $u->fresh();

    expect((new AvisoCadastro('recebido', $u))->render())->toContain('Recebemos o cadastro da <strong>Loja do Paulo</strong>')->toContain('1 dia útil');
    expect((new AvisoCadastro('novo', $u))->render())->toContain('Loja do Paulo')->toContain('CNPJ 11.222.333/0001-81')->toContain('(99) 90000-0000')->toContain('Abrir no painel');
    expect((new AvisoCadastro('aprovado', $u))->render())->toContain('já pode ver os preços de atacado');
    expect((new AvisoCadastro('recusado', $u))->render())->toContain('Motivo: vendemos só para lojas com CNPJ')->toContain('https://wa.me/');
});

it('autocadastro sem endereço: Meus dados (site) e a ficha do cliente (painel) abrem, e salvar cria o endereço', function () {
    $this->withoutVite();
    Mail::fake();
    $payload = payloadCadastro();
    $this->postJson('/api/cadastros', $payload)->assertCreated();
    $u = Usuario::where('email', 'carlos@example.test')->first();
    expect($u->Endereco)->toBeNull();

    $this->actingAs($u->fresh())->get('/meus-dados')->assertOk()
        ->assertSee('value="'.$payload['cidade_id'].'" selected', false);
    $this->actingAs($u->fresh())->put('/meus-dados', [
        'tipo_pessoa' => 2, 'nome' => 'Carlos Andrade', 'email' => 'carlos@example.test', 'cpf_cnpj' => '11.222.333/0001-81',
        'cep' => '65930-000', 'logradouro' => 'Rua Fictícia', 'bairro' => 'Centro', 'cidade_id' => $payload['cidade_id'],
    ])->assertRedirect('/meus-dados');
    expect($u->fresh()->Endereco?->logradouro)->toBe('Rua Fictícia');

    // ficha no painel de um autocadastro ainda sem endereço
    $outro = Usuario::find($this->postJson('/api/cadastros', payloadCadastro(['email' => 'outro@example.test', 'cpf_cnpj' => '52998224725']))->json('user.id'));
    actingAsAdmin();
    $this->getJson("/api/clientes/{$outro->id}")->assertOk()->assertJsonPath('endereco', null)
        ->assertJsonPath('dados.cidade.id', $payload['cidade_id']);
});
