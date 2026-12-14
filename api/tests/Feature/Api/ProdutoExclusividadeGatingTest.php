<?php

use App\Models\CarrinhoItem;
use App\Models\Produto;

/**
 * ADR 0015 — scope `Produto::visivelPara` aplicado em toda superfície que expõe
 * produto: catálogo, busca, detalhe, favoritos, carrinho (leitura/merge/validação
 * stateless) e recomendação. Ocultação sempre silenciosa (some da lista, 404 no
 * detalhe) — nunca 403, nunca sinaliza como "produto sumido".
 */
function addItemExclusivo($test, Produto $produto, $embalagem, int $quantidade = 1): void
{
    $test->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => $quantidade,
    ])->assertOk();
}

// ---------------------------------------------------------------------------
// Produto aberto — sempre visível, exclusivo=false
// ---------------------------------------------------------------------------

it('shows an aberto product (no segmento vínculo) to guest and any cliente, exclusivo=false', function () {
    $catalog = makeCatalogProduct(['title' => 'Aberto']);
    $produto = $catalog['produto'];

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.exclusivo', false);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.exclusivo', false);

    actingAsCliente();
    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 1);
});

// ---------------------------------------------------------------------------
// Catálogo / busca / detalhe — auth-aware
// ---------------------------------------------------------------------------

it('hides an exclusivo product from a guest in listing and search, 404 on detail', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Revenda']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/produtos?search=Exclusivo')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson("/api/produtos/{$produto->id}")->assertNotFound();
});

it('hides an exclusivo product from a non-eligible cliente (different segmento)', function () {
    $segmentoDoProduto = createSegmento(['nome' => 'Revenda']);
    $outroSegmento = createSegmento(['nome' => 'Atacado']);
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Revenda']);
    $produto = $catalog['produto'];
    $segmentoDoProduto->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $outroSegmento->clientes()->attach($cliente->id);

    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson("/api/produtos/{$produto->id}")->assertNotFound();
});

it('shows an exclusivo product to an eligible cliente with exclusivo=true', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Revenda']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $produto->id)
        ->assertJsonPath('data.0.exclusivo', true);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $produto->id)
        ->assertJsonPath('data.exclusivo', true);
});

it('hides an exclusivo product from all — including its own members — when the segmento is inativo', function () {
    $segmento = createSegmento(['ativo' => false]);
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Suspenso']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson("/api/produtos/{$produto->id}")->assertNotFound();
});

it('keeps a product exclusivo (not aberto) when its only segmento is inativo', function () {
    $segmento = createSegmento(['ativo' => false]);
    $catalog = makeCatalogProduct();
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    // Nem visitante nem qualquer outro cliente (não-membro) enxerga — continua
    // exclusivo, não "aberto", então segue oculto de todo mundo.
    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 0);

    $outroCliente = actingAsCliente();
    $this->getJson('/api/produtos')->assertOk()->assertJsonPath('meta.total', 0);
});

it('eligibility depends on interseção não-vazia — segmento partilhado entre vários concede acesso', function () {
    $segmento = createSegmento();
    $catalog = createCatalogProduto('Multi Segmento');
    $segmento->produtos()->attach($catalog->id);

    $clienteA = actingAsCliente();
    $segmento->clientes()->attach($clienteA->id);

    $this->getJson("/api/produtos/{$catalog->id}")->assertOk();
});

// ---------------------------------------------------------------------------
// Favoritos
// ---------------------------------------------------------------------------

it('omits an exclusivo favorito from a non-eligible cliente, silently', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Favorito']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    \App\Models\Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $this->getJson('/api/favoritos')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps an exclusivo favorito visible to an eligible cliente, with exclusivo=true', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Favorito']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    \App\Models\Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $this->getJson('/api/favoritos')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.exclusivo', true);
});

it('a favorito perdido some when the cliente is removed from the segmento (silent, como soft-deleted)', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Favorito']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    \App\Models\Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $this->getJson('/api/favoritos')->assertOk()->assertJsonCount(1, 'data');

    $segmento->clientes()->detach($cliente->id);

    $this->getJson('/api/favoritos')->assertOk()->assertJsonCount(0, 'data');
});

// ---------------------------------------------------------------------------
// Carrinho — reconciliação da leitura + merge do buffer do convidado
// ---------------------------------------------------------------------------

it('drops a cart item silently from GET /carrinhos when the cliente loses eligibility (no aviso, unlike embalagem_alterada)', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Carrinho']);
    $produto = $catalog['produto'];
    $embalagem = $catalog['quantidades']->first();
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    addItemExclusivo($this, $produto, $embalagem);

    $this->getJson('/api/carrinhos')->assertOk()->assertJsonCount(1, 'itens');

    $segmento->clientes()->detach($cliente->id);

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonCount(0, 'itens')
        ->assertJsonPath('tem_alteracoes', false);

    // O GET é read-only (ADR 0009) — a linha só é podada num write subsequente.
    expect(CarrinhoItem::where('produto_id', $produto->id)->exists())->toBeTrue();

    // Um write qualquer dispara `persist()`, que poda a linha órfã (exclusivo
    // perdido), mantendo as demais linhas intactas.
    $outro = makeCatalogProduct(['title' => 'Outro Aberto']);
    addItemExclusivo($this, $outro['produto'], $outro['quantidades']->first());

    expect(CarrinhoItem::where('produto_id', $produto->id)->exists())->toBeFalse();
    expect(CarrinhoItem::where('produto_id', $outro['produto']->id)->exists())->toBeTrue();
});

it('sync ignora item exclusivo não-elegível no merge do buffer do convidado, sem quebrar', function () {
    $segmento = createSegmento();
    $vivo = makeCatalogProduct();
    $exclusivo = makeCatalogProduct(['title' => 'Exclusivo Merge']);
    $segmento->produtos()->attach($exclusivo['produto']->id);

    actingAsCliente(); // não elegível — não entra no segmento

    $this->postJson('/api/carrinhos/sincronizacoes', [
        'itens' => [
            ['produto_id' => $vivo['produto']->id, 'quantidade_produto_id' => $vivo['quantidades']->first()->id, 'quantidade' => 1],
            ['produto_id' => $exclusivo['produto']->id, 'quantidade_produto_id' => $exclusivo['quantidades']->first()->id, 'quantidade' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'itens')
        ->assertJsonPath('itens.0.produto.id', $vivo['produto']->id);
});

it('sync inclui item exclusivo quando o cliente é elegível', function () {
    $segmento = createSegmento();
    $exclusivo = makeCatalogProduct(['title' => 'Exclusivo Merge Elegivel']);
    $segmento->produtos()->attach($exclusivo['produto']->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->postJson('/api/carrinhos/sincronizacoes', [
        'itens' => [
            ['produto_id' => $exclusivo['produto']->id, 'quantidade_produto_id' => $exclusivo['quantidades']->first()->id, 'quantidade' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'itens');
});

it('bloqueia adicionar item exclusivo não-elegível diretamente via POST /carrinhos/itens', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Add']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    actingAsCliente();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $catalog['quantidades']->first()->id,
        'quantidade' => 1,
    ])->assertStatus(422);
});

// #89: o app pode mostrar o catálogo antigo por até 5 min depois que o Cliente
// sai do Segmento; o servidor é quem impede a compra do exclusivo nesse intervalo.
it('recusa carrinho e pedido com exclusivo depois que o cliente sai do segmento', function () {
    \Illuminate\Support\Facades\Mail::fake();
    createAdminRecipient();
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Saida']);
    $produto = $catalog['produto'];
    $embalagem = $catalog['quantidades']->first();
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    addItemExclusivo($this, $produto, $embalagem);

    $segmento->clientes()->detach($cliente->id);

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => 1,
    ])->assertStatus(422);

    $this->postJson('/api/pedidos', ['produtos' => [cartPayload($produto, $embalagem)]])
        ->assertStatus(422)
        ->assertJsonPath('items.0.produto_id', $produto->id);

    $this->assertDatabaseCount('pedidos', 0);
});

// ---------------------------------------------------------------------------
// Validação stateless do carrinho (site) — POST /carrinhos/validacoes
// ---------------------------------------------------------------------------

it('validação stateless trata item exclusivo não-elegível como indisponível, para convidado', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Validacao']);
    $produto = $catalog['produto'];
    $embalagem = $catalog['quantidades']->first();
    $segmento->produtos()->attach($produto->id);

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($produto, $embalagem)],
    ])
        ->assertOk()
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonCount(1, 'items');
});

it('validação stateless aprova item exclusivo para cliente elegível', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Exclusivo Validacao Elegivel']);
    $produto = $catalog['produto'];
    $embalagem = $catalog['quantidades']->first();
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->postJson('/api/carrinhos/validacoes', [
        'produtos' => [cartPayload($produto, $embalagem)],
    ])
        ->assertOk()
        ->assertJson(['code' => 'CART_VALIDATION_OK', 'items' => []]);
});

// ---------------------------------------------------------------------------
// Recomendação — pool nunca sugere exclusivo a não-elegível
// ---------------------------------------------------------------------------

it('recomendação nunca sugere produto exclusivo a convidado não-elegível', function () {
    $segmento = createSegmento();
    $x = createCatalogProduto('Gatilho');
    $exclusivo = comEmbalagem(createCatalogProduto('Recomendado Exclusivo'));
    $segmento->produtos()->attach($exclusivo->id);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $exclusivo->id]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-exclusivo-1',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toHaveCount(0);
});

it('item exclusivo não-elegível no carrinho não influencia o scoring da recomendação', function () {
    // Regra por categoria da MESMA categoria do produto exclusivo: sem o gate na
    // entrada do ranking, o item exclusivo do payload dispararia a regra via
    // cartCategoriaIds; com o gate, o produto nem entra no pool de scoring.
    $segmento = createSegmento();
    $exclusivo = makeCatalogProduct(['title' => 'Exclusivo Scoring']);
    $segmento->produtos()->attach($exclusivo['produto']->id);

    $recomendado = makeCatalogProduct(['title' => 'Recomendado Aberto']);
    createRecomendacao([
        'gatilho_tipo' => 'categoria',
        'gatilho_categoria_id' => $exclusivo['categoria']->id,
        'produto_recomendado_id' => $recomendado['produto']->id,
    ]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $exclusivo['produto']->id]],
        'device_id' => 'guest-scoring-1',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toHaveCount(0);
});

it('id de produto exclusivo não-elegível no payload não dispara regra por produto (#118)', function () {
    $segmento = createSegmento();
    $exclusivo = makeCatalogProduct(['title' => 'Exclusivo Gatilho'])['produto'];
    $segmento->produtos()->attach($exclusivo->id);
    $recomendado = makeCatalogProduct(['title' => 'Recomendado Aberto'])['produto'];
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $exclusivo->id, 'produto_recomendado_id' => $recomendado->id]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $exclusivo->id]],
        'device_id' => 'guest-gatilho-118',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toHaveCount(0);
    $this->assertDatabaseMissing('recomendacao_eventos', ['tipo' => 'disparo']);
});

it('favoritos sync não persiste id de produto exclusivo não-elegível', function () {
    $segmento = createSegmento();
    $aberto = makeCatalogProduct(['title' => 'Aberto Sync']);
    $exclusivo = makeCatalogProduct(['title' => 'Exclusivo Sync']);
    $segmento->produtos()->attach($exclusivo['produto']->id);

    $cliente = actingAsCliente(); // não elegível

    $this->postJson('/api/favoritos/sincronizacoes', [
        'produto_ids' => [$aberto['produto']->id, $exclusivo['produto']->id],
    ])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    expect(\App\Models\Favorito::where('usuario_id', $cliente->id)->pluck('produto_id')->all())
        ->toBe([$aberto['produto']->id]);
});

it('recomendação sugere produto exclusivo ao cliente elegível, com exclusivo=true no card', function () {
    $segmento = createSegmento();
    $x = createCatalogProduto('Gatilho');
    $exclusivo = comEmbalagem(createCatalogProduto('Recomendado Exclusivo'));
    $segmento->produtos()->attach($exclusivo->id);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $exclusivo->id]);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
    ]);

    $response->assertOk();
    $recomendacoes = $response->json('recomendacoes');

    expect($recomendacoes)->toHaveCount(1)
        ->and($recomendacoes[0]['produto']['id'])->toBe($exclusivo->id)
        ->and($recomendacoes[0]['produto']['exclusivo'])->toBeTrue();
});
