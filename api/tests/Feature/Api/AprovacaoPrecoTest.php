<?php

use App\Models\Favorito;
use App\Models\Usuario;
use Illuminate\Support\Facades\Mail;

// Cadastro com aprovação antes do preço: com a trava `aprovacao.preco`, preço só para cliente aprovado
// (e admin) e carrinho/pedido recusados no servidor. Desligada, tudo como antes.

function produtoComPreco(): array
{
    return makeCatalogProduct(['quantidades' => [
        ['prev_price' => 150.0, 'price' => 123.45, 'quantidade' => 1],
        ['prev_price' => null, 'price' => 99.9, 'quantidade' => 10],
    ]]);
}

function aprovado(): Usuario
{
    $u = createCliente();
    $u->forceFill(['aprovacao' => Usuario::APROVACAO_APROVADO])->save();

    return $u;
}

/** As respostas de catálogo que serializam embalagem (listagem, detalhe, categoria, busca, contagens, recomendações). */
function respostasDoCatalogo(array $catalog): array
{
    $produto = $catalog['produto'];
    $gatilho = makeCatalogProduct(['title' => 'Gatilho'])['produto'];
    createRecomendacao(['gatilho_produto_id' => $gatilho->id, 'produto_recomendado_id' => $produto->id]);

    return [
        test()->getJson('/api/produtos')->assertOk(),
        test()->getJson('/api/produtos?search=Produto')->assertOk(),
        test()->getJson("/api/produtos/{$produto->id}")->assertOk(),
        test()->getJson("/api/categorias/{$produto->categoria_id}/produtos")->assertOk(),
        test()->getJson('/api/categorias/contagens')->assertOk(),
        test()->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $gatilho->id]], 'device_id' => 'dev-1'])->assertOk(),
    ];
}

function semPreco($resposta): void
{
    expect($resposta->getContent())->not->toContain('"price"')->not->toContain('"prev_price"')
        ->not->toContain('123.45')->not->toContain('99.9');
}

it('trava ligada, visitante vê o catálogo (embalagens) sem preço em nenhum endpoint', function () {
    config(['aprovacao.preco' => true]);
    $catalog = produtoComPreco();
    $respostas = respostasDoCatalogo($catalog);

    foreach ($respostas as $r) {
        semPreco($r);
    }
    // O catálogo segue inteiro: produto e pacotes (rótulo) continuam lá.
    expect($respostas[2]->getContent())->toContain('Produto Teste')->toContain('10 unidades');
});

it('trava ligada, pendente: catálogo e favoritos sem preço', function () {
    config(['aprovacao.preco' => true]);
    $cliente = actingAsCliente();
    $catalog = produtoComPreco();
    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $catalog['produto']->id]);

    foreach ([...respostasDoCatalogo($catalog), $this->getJson('/api/favoritos')->assertOk()] as $r) {
        semPreco($r);
    }
});

it('trava ligada, recusado também não vê preço nem compra', function () {
    config(['aprovacao.preco' => true]);
    $u = createCliente();
    $u->forceFill(['aprovacao' => Usuario::APROVACAO_RECUSADO])->save();
    actingAsCliente($u);
    $catalog = produtoComPreco();

    semPreco($this->getJson("/api/produtos/{$catalog['produto']->id}")->assertOk());
    $this->getJson('/api/carrinhos')->assertStatus(403)->assertJsonPath('code', 'aprovacao_pendente');
});

it('trava ligada, aprovado e admin veem o preço', function () {
    config(['aprovacao.preco' => true]);
    $catalog = produtoComPreco();
    actingAsCliente(aprovado());
    $this->getJson("/api/produtos/{$catalog['produto']->id}")->assertOk()->assertSee('123.45');

    actingAsAdmin();
    $this->getJson("/api/produtos/{$catalog['produto']->id}")->assertOk()->assertSee('123.45');
});

it('trava ligada, ordenação por preço é ignorada para quem não vê preço (não revela a ordem)', function () {
    config(['aprovacao.preco' => true]);
    $caro = makeCatalogProduct(['title' => 'A caro', 'quantidades' => [['prev_price' => null, 'price' => 90, 'quantidade' => 1]]]);
    makeCatalogProduct(['title' => 'B barato', 'quantidades' => [['prev_price' => null, 'price' => 10, 'quantidade' => 1]]]);

    $titulos = fn () => collect($this->getJson('/api/produtos?sort=preco')->assertOk()->json('data'))->pluck('title')->all();
    expect($titulos())->toBe(['A caro', 'B barato']);

    actingAsCliente(aprovado());
    expect($titulos())->toBe(['B barato', 'A caro']);
});

it('trava ligada, carrinho e validação: 401 visitante, 403 pendente, ok aprovado', function () {
    config(['aprovacao.preco' => true]);
    $catalog = produtoComPreco();
    $payload = ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first())]];

    $this->postJson('/api/carrinhos/validacoes', $payload)->assertStatus(401)->assertJsonPath('code', 'cadastro_necessario');

    actingAsCliente();
    $this->postJson('/api/carrinhos/validacoes', $payload)->assertStatus(403)->assertJsonPath('code', 'aprovacao_pendente');
    $this->getJson('/api/carrinhos')->assertStatus(403);
    $this->postJson('/api/carrinhos/itens', ['produto_id' => $catalog['produto']->id, 'quantidade_produto_id' => $catalog['quantidades']->first()->id, 'quantidade' => 1])->assertStatus(403);
    $this->postJson('/api/carrinhos/sincronizacoes', ['itens' => []])->assertStatus(403);

    actingAsCliente(aprovado());
    $this->postJson('/api/carrinhos/validacoes', $payload)->assertOk();
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first());
    $this->getJson('/api/carrinhos')->assertOk()->assertSee('123.45');
});

it('trava ligada, pedido: o checkout de convidado deixa de existir; pendente é recusado; aprovado compra', function () {
    config(['aprovacao.preco' => true]);
    Mail::fake();
    createAdminRecipient();
    $catalog = produtoComPreco();
    $convidado = [
        'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first())],
        'nome' => 'Convidado Fictício', 'email' => 'convidado@example.test', 'telefone' => '(85) 99999-0000',
    ];

    $this->postJson('/api/pedidos', $convidado)->assertStatus(401);

    actingAsCliente();
    $this->postJson('/api/pedidos', ['produtos' => $convidado['produtos']])->assertStatus(403);

    actingAsCliente(aprovado());
    $this->postJson('/api/pedidos', ['produtos' => $convidado['produtos']])->assertOk();
    $this->assertDatabaseCount('pedidos', 1);
});

it('trava desligada (prod como hoje), a configuração vem desligada', function () {
    expect(config('aprovacao.preco'))->toBeFalse();
});

it('trava desligada (prod como hoje), visitante e pendente veem preço e a ordenação por preço vale', function () {
    $catalog = produtoComPreco();
    foreach (respostasDoCatalogo($catalog) as $i => $r) {
        if ($i !== 4) { // contagens não serializa embalagem
            expect($r->getContent())->toContain('"price"');
        }
    }
    makeCatalogProduct(['title' => 'A caro', 'quantidades' => [['prev_price' => null, 'price' => 900, 'quantidade' => 1]]]);
    actingAsCliente();
    expect(collect($this->getJson('/api/produtos?sort=-preco')->json('data'))->pluck('title')->first())->toBe('A caro');
});

it('trava desligada (prod como hoje), checkout de convidado e carrinho do pendente seguem funcionando', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = produtoComPreco();
    $produtos = [cartPayload($catalog['produto'], $catalog['quantidades']->first())];

    $this->postJson('/api/carrinhos/validacoes', ['produtos' => $produtos])->assertOk();
    $this->postJson('/api/pedidos', ['produtos' => $produtos, 'nome' => 'Convidado Fictício', 'email' => 'convidado@example.test', 'telefone' => '(85) 99999-0000'])->assertOk();

    actingAsCliente();
    $this->getJson('/api/carrinhos')->assertOk();
});

it('cadastro novo nasce pendente; cliente criado no painel nasce aprovado', function () {
    expect(createCliente()->aprovacao)->toBe(Usuario::APROVACAO_PENDENTE);

    actingAsAdmin();
    $ec = createEstadoCidade();
    \Illuminate\Support\Facades\Notification::fake();
    Mail::fake();
    $this->postJson('/api/clientes', [
        'nome' => 'Loja Fictícia', 'email' => 'loja@example.test', 'status_id' => 1, 'tipo_pessoa' => 1,
        'cpf_cnpj' => '529.982.247-25', 'telefone' => '(85) 99999-0000', 'whatsapp' => '(85) 99999-0000',
        'cep' => '60000-000', 'logradouro' => 'Rua Teste', 'numero' => '1', 'bairro' => 'Centro', 'cidade_id' => $ec['cidade']->id,
    ])->assertSuccessful();
    expect(Usuario::where('email', 'loja@example.test')->value('aprovacao'))->toBe(Usuario::APROVACAO_APROVADO);
});

/** Site (Blade): a vitrine lê o preço direto do model, então o `getHidden` não basta: a view consulta `Preco::oculto()`. */
function vitrineComPromo(): string
{
    test()->withoutVite();
    $produto = makeCatalogProduct(['title' => 'Capa Vitrine', 'quantidades' => [
        ['prev_price' => 150.0, 'price' => 123.45, 'quantidade' => 1],
    ]])['produto'];

    return '/categorias/'.$produto->Categoria->slug;
}

it('site, trava ligada: visitante e pendente veem a vitrine sem preço, sem "de" da promoção e sem Adicionar', function () {
    config(['aprovacao.preco' => true]);
    $categoria = vitrineComPromo();

    foreach (['/', $categoria, '/?busca=Vitrine'] as $url) {
        $this->get($url)->assertOk()->assertSee('Capa Vitrine')
            ->assertDontSee('R$', false)->assertDontSee('produto__action-label', false)->assertDontSee('produtos__item produto produto--promo', false);
    }
    $this->actingAs(createCliente())->get($categoria)->assertOk()->assertSee('Capa Vitrine')
        ->assertDontSee('R$', false)->assertDontSee('produto__action-label', false)->assertDontSee('button-carrinho__price', false);
});

it('site, trava ligada: aprovado vê preço e compra; visitante e pendente não chegam ao checkout', function () {
    config(['aprovacao.preco' => true]);
    $categoria = vitrineComPromo();

    $this->get('/minha-compra')->assertRedirect(route('login', ['voltar' => url('minha-compra')]));
    $this->actingAs(createCliente())->get('/minha-compra')->assertRedirect(route('home'));

    app('auth')->forgetGuards(); // o guard sanctum guarda o 1º usuário entre requisições do mesmo teste
    $this->actingAs(aprovado())->get($categoria)->assertOk()
        ->assertSee('R$ 123,45', false)->assertSee('R$ 150,00', false)->assertSee('produto__action-label', false);
    $this->get('/minha-compra')->assertOk();
});

it('site, trava desligada: igual a hoje (visitante vê o "de" e Adicionar e chega ao checkout; logado vê o preço)', function () {
    $categoria = vitrineComPromo();

    $this->get($categoria)->assertOk()->assertSee('R$ 150,00', false)->assertDontSee('R$ 123,45', false)
        ->assertSee('produto__action-label', false);
    $this->get('/minha-compra')->assertOk();
    $this->actingAs(createCliente())->get($categoria)->assertOk()->assertSee('R$ 123,45', false);
});

it('header X-Preco-Visivel diz ao app se o preço sai (franja, preço e Adicionar)', function () {
    $this->getJson('/api/produtos')->assertHeader('X-Preco-Visivel', '1');

    config(['aprovacao.preco' => true]);
    $this->getJson('/api/produtos')->assertHeader('X-Preco-Visivel', '0');
    \Laravel\Sanctum\Sanctum::actingAs(aprovado());
    $this->getJson('/api/produtos')->assertHeader('X-Preco-Visivel', '1');
});
