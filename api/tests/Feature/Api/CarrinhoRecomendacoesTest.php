<?php

use App\Models\RecomendacaoEvento;

// ---------------------------------------------------------------------------
// Ranqueamento / shape do payload
// ---------------------------------------------------------------------------

it('post carrinhos recomendacoes devolve produtos ranqueados para logado', function () {
    $filtro = createFiltro('tema', 'Tema');
    $vermelho = createOpcao($filtro, 'vermelho', 'Vermelho');

    actingAsCliente();
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y', [$vermelho->id]));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
    ]);

    $response->assertOk();
    $recomendacoes = $response->json('recomendacoes');

    expect($recomendacoes)->toHaveCount(1)
        ->and($recomendacoes[0]['produto']['id'])->toBe($y->id)
        // a chave legada `filtro_opcoes` saiu do card (o app não a lê; ADR 0022)
        ->and($recomendacoes[0]['produto'])->not->toHaveKey('filtro_opcoes')
        ->and($recomendacoes[0]['recomendacao_id'])->not->toBeNull();
});

it('post carrinhos recomendacoes funciona para convidado via device_id no corpo', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-device-1',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toHaveCount(1);

    $this->assertDatabaseHas('recomendacao_eventos', [
        'tipo' => 'servida',
        'produto_recomendado_id' => $y->id,
        'usuario_id' => null,
        'device_id' => 'guest-device-1',
    ]);
});

it('pool vazio devolve lista vazia', function () {
    $x = createCatalogProduto('X');

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-device-2',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toBe([]);
});

// ---------------------------------------------------------------------------
// Telemetria (disparo/servida)
// ---------------------------------------------------------------------------

it('derive grava disparo para regras que casaram', function () {
    config(['recomendacao.teto_n' => 2]);

    $x = createCatalogProduto('X');
    $y1 = comEmbalagem(createCatalogProduto('Y1'));
    $y2 = comEmbalagem(createCatalogProduto('Y2'));
    $y3 = comEmbalagem(createCatalogProduto('Y3'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y1->id]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y2->id]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y3->id]);

    $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-device-3',
    ])->assertOk();

    $this->assertDatabaseCount('recomendacao_eventos', 5); // 3 disparo + 2 servida
    expect(RecomendacaoEvento::where('tipo', 'disparo')->count())->toBe(3);
});

it('derive grava servida apenas para os servidos', function () {
    config(['recomendacao.teto_n' => 2]);

    $x = createCatalogProduto('X');
    $y1 = comEmbalagem(createCatalogProduto('Y1'));
    $y2 = comEmbalagem(createCatalogProduto('Y2'));
    $y3 = comEmbalagem(createCatalogProduto('Y3'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y1->id, 'prioridade' => 3]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y2->id, 'prioridade' => 2]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y3->id, 'prioridade' => 1]);

    $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-device-4',
    ])->assertOk();

    $servidas = RecomendacaoEvento::where('tipo', 'servida')->pluck('produto_recomendado_id')->all();
    expect($servidas)->toHaveCount(2)
        ->and($servidas)->toContain($y1->id, $y2->id)
        ->and($servidas)->not->toContain($y3->id);
});

it('duas chamadas iguais devolvem a mesma ordem', function () {
    actingAsCliente();
    $x = createCatalogProduto('X');
    collect(range(1, 4))->each(function (int $i) use ($x) {
        $y = comEmbalagem(createCatalogProduto("Y{$i}"));
        createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);
    });

    $payload = ['produtos' => [['id' => $x->id]]];

    $primeira = $this->postJson('/api/carrinhos/recomendacoes', $payload)->assertOk();
    $segunda = $this->postJson('/api/carrinhos/recomendacoes', $payload)->assertOk();

    $ordemPrimeira = collect($primeira->json('recomendacoes'))->pluck('produto.id');
    $ordemSegunda = collect($segunda->json('recomendacoes'))->pluck('produto.id');

    expect($ordemPrimeira->all())->toBe($ordemSegunda->all());
});

// ---------------------------------------------------------------------------
// Impressões
// ---------------------------------------------------------------------------

it('impressoes grava evento vista', function () {
    $recomendacao = createRecomendacao();

    $response = $this->postJson('/api/carrinhos/recomendacoes/impressoes', [
        'recomendacao_id' => $recomendacao->id,
        'produto_recomendado_id' => $recomendacao->produto_recomendado_id,
        'device_id' => 'guest-device-5',
    ]);

    $response->assertNoContent();

    $this->assertDatabaseHas('recomendacao_eventos', [
        'tipo' => 'vista',
        'recomendacao_id' => $recomendacao->id,
        'produto_recomendado_id' => $recomendacao->produto_recomendado_id,
        'device_id' => 'guest-device-5',
    ]);
});

it('impressoes rejeita par recomendacao produto que nao coincide', function () {
    $recomendacao = createRecomendacao();
    $outroProduto = createCatalogProduto('Outro Produto');

    $response = $this->postJson('/api/carrinhos/recomendacoes/impressoes', [
        'recomendacao_id' => $recomendacao->id,
        'produto_recomendado_id' => $outroProduto->id,
        'device_id' => 'guest-device-5b',
    ]);

    $response->assertUnprocessable();
    $this->assertDatabaseCount('recomendacao_eventos', 0);
});

// ---------------------------------------------------------------------------
// Exclusões
// ---------------------------------------------------------------------------

it('produto indisponivel nao aparece no payload', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);
    $y->delete();

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id]],
        'device_id' => 'guest-device-6',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toBe([]);
});

it('itens do carrinho nunca se recomendam', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $response = $this->postJson('/api/carrinhos/recomendacoes', [
        'produtos' => [['id' => $x->id], ['id' => $y->id]],
        'device_id' => 'guest-device-7',
    ]);

    $response->assertOk();
    expect($response->json('recomendacoes'))->toBe([]);
});

// ---------------------------------------------------------------------------
// Supressão ponta-a-ponta
// ---------------------------------------------------------------------------

it('evento vista sem conversao alimenta supressao ponta a ponta', function () {
    actingAsCliente();
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y Suprimido'));
    $proximo = comEmbalagem(createCatalogProduto('Proximo Da Fila'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id, 'prioridade' => 5]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $proximo->id, 'prioridade' => 1]);

    $primeira = $this->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $x->id]]])->assertOk();
    $servidaY = collect($primeira->json('recomendacoes'))->firstWhere('produto.id', $y->id);
    expect($servidaY)->not->toBeNull();

    collect(range(1, 3))->each(function () use ($servidaY, $y) {
        $this->postJson('/api/carrinhos/recomendacoes/impressoes', [
            'recomendacao_id' => $servidaY['recomendacao_id'],
            'produto_recomendado_id' => $y->id,
        ])->assertNoContent();
    });

    $depois = $this->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $x->id]]])->assertOk();
    $idsDepois = collect($depois->json('recomendacoes'))->pluck('produto.id');

    expect($idsDepois)->not->toContain($y->id)
        ->and($idsDepois)->toContain($proximo->id);
});

// ---------------------------------------------------------------------------
// Brinde ganho não é recomendado (#149)
// ---------------------------------------------------------------------------

function carrinhoComBrinde(float $condicao): array
{
    actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3); // subtotal 300
    $chaveiro = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    createBrinde(['condicao_valor' => $condicao, 'brinde_produto_id' => $chaveiro->id]);
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $chaveiro->id]);

    return [$catalog['produto'], $chaveiro];
}

it('logado: o produto do brinde ganho no carrinho não é recomendado (#149)', function () {
    [$item] = carrinhoComBrinde(250);

    $this->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $item->id]]])
        ->assertOk()->assertJsonCount(0, 'recomendacoes');
});

it('logado: sem brinde ganho (a regra só no hint), o produto continua recomendável (#149)', function () {
    [$item, $chaveiro] = carrinhoComBrinde(500);

    $this->postJson('/api/carrinhos/recomendacoes', ['produtos' => [['id' => $item->id]]])
        ->assertOk()->assertJsonPath('recomendacoes.0.produto.id', $chaveiro->id);
});
