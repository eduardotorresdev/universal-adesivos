<?php

use App\Models\CarrinhoItem;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Support\Variacoes;

// Variações de produto (#180, ADR 0019): grupos de opção no produto e a quantidade
// da linha detalhada por combinação, sem mudar a chave do carrinho.

function produtoComVariacoes(array $overrides = []): array
{
    $catalogo = makeCatalogProduct($overrides);
    $catalogo['produto']->update(['variacoes' => [
        ['nome' => 'Modelo', 'valores' => ['KS', 'ES']],
        ['nome' => 'Cor', 'valores' => ['Azul', 'Preto']],
    ]]);

    return $catalogo;
}

it('salva os grupos de variação no cadastro do produto, limpos, e os expõe no catálogo', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();

    $this->postJson('/api/produtos', [
        'title' => 'Adesivo Titan 125',
        'description' => null,
        'status_id' => 1,
        'categoria_id' => $base['categoria']->id,
        'fotos' => [['id' => createFoto()->id]],
        'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '10,00']],
        'variacoes' => [
            ['nome' => ' Modelo ', 'valores' => ['KS', 'ES', 'KS']],
            ['nome' => 'Cor', 'valores' => ['Azul']],
        ],
    ])->assertOk();

    $produto = Produto::where('title', 'Adesivo Titan 125')->firstOrFail();
    expect($produto->variacoes)->toBe([
        ['nome' => 'Modelo', 'valores' => ['KS', 'ES']],
        ['nome' => 'Cor', 'valores' => ['Azul']],
    ]);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.variacoes.0.nome', 'Modelo')
        ->assertJsonPath('data.variacoes.1.valores', ['Azul']);
});

it('rejeita grupo de variação sem nome ou sem valores', function () {
    actingAsAdmin();

    $this->postJson('/api/produtos', ['variacoes' => [['nome' => '', 'valores' => []]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['variacoes.0.nome', 'variacoes.0.valores']);
});

it('guarda o detalhamento por combinação no carrinho e a quantidade vira a soma', function () {
    actingAsCliente();
    $catalogo = produtoComVariacoes();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => 99, // o servidor ignora: a soma do detalhamento manda
        'variacoes' => [
            ['opcoes' => ['KS', 'Azul'], 'quantidade' => 2],
            ['opcoes' => ['ES', 'Preto'], 'quantidade' => 1],
            ['opcoes' => ['KS', 'Azul'], 'quantidade' => 1],   // repetida: soma
            ['opcoes' => ['XX', 'Azul'], 'quantidade' => 5],   // não existe: descarta
            ['opcoes' => ['KS'], 'quantidade' => 5],           // incompleta: descarta
        ],
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 4)
        ->assertJsonPath('itens.0.variacoes', [
            ['opcoes' => ['KS', 'Azul'], 'quantidade' => 3],
            ['opcoes' => ['ES', 'Preto'], 'quantidade' => 1],
        ])
        ->assertJsonPath('totais.quantidade_total', 4);

    expect(CarrinhoItem::count())->toBe(1);
});

it('PATCH com detalhamento novo recalcula a quantidade; só quantidade divergente zera o detalhamento', function () {
    actingAsCliente();
    $catalogo = produtoComVariacoes();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => 2,
        'variacoes' => [['opcoes' => ['KS', 'Azul'], 'quantidade' => 2]],
    ])->assertOk();

    $this->patchJson("/api/carrinhos/itens/{$produto->id}", [
        'variacoes' => [['opcoes' => ['ES', 'Azul'], 'quantidade' => 5]],
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 5)
        ->assertJsonPath('itens.0.variacoes.0.opcoes', ['ES', 'Azul']);

    // Cliente antigo, sem grade: muda só o total.
    $this->patchJson("/api/carrinhos/itens/{$produto->id}", ['quantidade' => 7])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 7)
        ->assertJsonPath('itens.0.variacoes', null);
});

it('produto sem variações ignora o detalhamento enviado', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $catalogo['produto']->id,
        'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
        'quantidade' => 3,
        'variacoes' => [['opcoes' => ['KS', 'Azul'], 'quantidade' => 9]],
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 3)
        ->assertJsonPath('itens.0.variacoes', null);
});

it('reconcilia na leitura: cor removida do produto sai do detalhamento e da quantidade', function () {
    actingAsCliente();
    $catalogo = produtoComVariacoes();
    $produto = $catalogo['produto'];

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
        'quantidade' => 3,
        'variacoes' => [
            ['opcoes' => ['KS', 'Azul'], 'quantidade' => 2],
            ['opcoes' => ['KS', 'Preto'], 'quantidade' => 1],
        ],
    ])->assertOk();

    $produto->update(['variacoes' => [
        ['nome' => 'Modelo', 'valores' => ['KS', 'ES']],
        ['nome' => 'Cor', 'valores' => ['Azul']],
    ]]);

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 2)
        ->assertJsonPath('itens.0.variacoes', [['opcoes' => ['KS', 'Azul'], 'quantidade' => 2]]);
});

it('funde o buffer do convidado com o detalhamento no login', function () {
    actingAsCliente();
    $catalogo = produtoComVariacoes();

    $this->postJson('/api/carrinhos/sincronizacoes', [
        'itens' => [[
            'produto_id' => $catalogo['produto']->id,
            'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
            'quantidade' => 1,
            'variacoes' => [['opcoes' => ['ES', 'Preto'], 'quantidade' => 4]],
        ]],
    ])
        ->assertOk()
        ->assertJsonPath('itens.0.quantidade', 4)
        ->assertJsonPath('itens.0.variacoes.0.opcoes', ['ES', 'Preto']);
});

it('congela o detalhamento no pedido e cobra pela soma', function () {
    seedOrderStatuses();
    $catalogo = produtoComVariacoes();
    $produto = $catalogo['produto'];
    $embalagem = $catalogo['quantidades']->first();

    $payload = cartPayload($produto, $embalagem, ['quantidade' => 1]);
    $payload['variacoes'] = [
        ['opcoes' => ['KS', 'Azul'], 'quantidade' => 2],
        ['opcoes' => ['ES', 'Preto'], 'quantidade' => 1],
    ];

    $this->postJson('/api/carrinhos/validacoes', ['produtos' => [$payload]])
        ->assertOk()
        ->assertJsonPath('subtotal', round($embalagem->price * 3, 2));

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '11999990000',
        'produtos' => [$payload],
    ])->assertSuccessful();

    $linha = PedidoProduto::where('original_id', $produto->id)->firstOrFail();
    expect($linha->quantidade)->toBe(3)
        ->and($linha->variacoes)->toBe([
            ['opcoes' => ['KS', 'Azul'], 'quantidade' => 2],
            ['opcoes' => ['ES', 'Preto'], 'quantidade' => 1],
        ])
        ->and($linha->variacoes_resumo)->toBe('2× KS / Azul, 1× ES / Preto');

    // Snapshot: mudar o produto depois não altera o pedido.
    $produto->update(['variacoes' => null]);
    expect($linha->fresh()->variacoes_resumo)->toBe('2× KS / Azul, 1× ES / Preto');
});

it('pedido de cliente antigo (sem detalhamento) para produto com variações segue aceito', function () {
    seedOrderStatuses();
    $catalogo = produtoComVariacoes();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '11999990000',
        'produtos' => [cartPayload($catalogo['produto'], $catalogo['quantidades']->first(), ['quantidade' => 2])],
    ])->assertSuccessful();

    $linha = PedidoProduto::where('original_id', $catalogo['produto']->id)->firstOrFail();
    expect($linha->quantidade)->toBe(2)->and($linha->variacoes)->toBeNull();
});

it('Variacoes::normalizar devolve null sem grupos ou sem entrada válida', function () {
    $produto = new Produto(['variacoes' => [['nome' => 'Cor', 'valores' => ['Azul']]]]);

    expect(Variacoes::normalizar(new Produto, [['opcoes' => ['Azul'], 'quantidade' => 1]]))->toBeNull()
        ->and(Variacoes::normalizar($produto, 'lixo'))->toBeNull()
        ->and(Variacoes::normalizar($produto, [['opcoes' => ['Azul'], 'quantidade' => 0]]))->toBeNull()
        ->and(Variacoes::normalizar($produto, [['opcoes' => ['Azul'], 'quantidade' => '2']]))
        ->toBe([['opcoes' => ['Azul'], 'quantidade' => 2]]);
});

it('avisa no resumo quando o admin ajusta a quantidade de uma linha com variações', function () {
    $linha = new PedidoProduto(['quantidade' => 5, 'variacoes' => [['opcoes' => ['KS', 'Azul'], 'quantidade' => 2]]]);

    expect($linha->variacoes_resumo)->toBe('2× KS / Azul (total ajustado para 5)');
});

it('não fecha pedido quando uma combinação enviada saiu do produto: volta como item desatualizado', function () {
    seedOrderStatuses();
    $catalogo = produtoComVariacoes();
    $payload = cartPayload($catalogo['produto'], $catalogo['quantidades']->first(), ['quantidade' => 3]);
    $payload['variacoes'] = [
        ['opcoes' => ['KS', 'Azul'], 'quantidade' => 2],
        ['opcoes' => ['KS', 'Verde'], 'quantidade' => 1], // cor que não existe (mais)
    ];

    $this->postJson('/api/pedidos', ['nome' => 'Cliente', 'telefone' => '11999990000', 'produtos' => [$payload]])
        ->assertStatus(422)
        ->assertJsonPath('code', 'CART_ITEM_STALE_QUANTIDADE')
        ->assertJsonPath('items.0.variacoes_alteradas', true)
        ->assertJsonPath('items.0.resolved_variacoes', [['opcoes' => ['KS', 'Azul'], 'quantidade' => 2]]);

    expect(PedidoProduto::count())->toBe(0);
});

it('descarta combinação com quantidade acima do teto', function () {
    actingAsCliente();
    $catalogo = produtoComVariacoes();

    $this->postJson('/api/carrinhos/itens', [
        'produto_id' => $catalogo['produto']->id,
        'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
        'quantidade' => 1,
        'variacoes' => [['opcoes' => ['KS', 'Azul'], 'quantidade' => 10000]],
    ])->assertStatus(422)->assertJsonValidationErrors(['variacoes.0.quantidade']);
});

it('include_disabled em categorias/facetas só vale para admin (não fura o gate de exclusivos)', function () {
    $exclusivo = createCatalogProduto('Adesivo Titan', [], createTipo('adesivos-moto', 'Adesivos de moto'));
    createSegmento()->produtos()->attach($exclusivo->id);

    expect($this->getJson('/api/categorias/facetas?include_disabled=1')->assertOk()->json('data.0.options'))->toBe([]);

    actingAsAdmin();
    expect($this->getJson('/api/categorias/facetas?include_disabled=1')->json('data.0.options.0.slug'))->toBe('adesivos-moto');
});
