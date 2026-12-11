<?php

use App\Models\CarrinhoItem;
use App\Models\Produto;

/**
 * Simula a edição do produto no cadastro, que (ProdutosController::update)
 * soft-deleta TODAS as embalagens e recria — rotacionando os ids.
 */
function recriarEmbalagens(Produto $produto, int $tipoId, array $defs): void
{
    foreach ($produto->Quantidades()->get() as $q) {
        $q->delete();
    }

    foreach ($defs as $def) {
        $produto->quantidades()->create([
            'prev_price' => $def['prev_price'] ?? null,
            'price' => $def['price'],
            'quantidade' => $def['quantidade'],
            'quantidade_tipo_id' => $tipoId,
        ]);
    }
}

function adicionar($test, $produto, $embalagem, int $qtd = 1): void
{
    $test->postJson('/api/carrinhos/itens', [
        'produto_id' => $produto->id,
        'quantidade_produto_id' => $embalagem->id,
        'quantidade' => $qtd,
    ])->assertOk();
}

it('remapeia em silêncio quando o pacote escolhido sobrevive por valor', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct(); // pacote default: quantidade 10
    $produto = $catalogo['produto'];
    adicionar($this, $produto, $catalogo['quantidades']->first(), 2);

    // edição recria a MESMA quantidade (10) — id novo, valor igual
    recriarEmbalagens($produto, $catalogo['tipo']->id, [
        ['price' => 99.0, 'quantidade' => 10],
    ]);
    $novaEmb = $produto->Quantidades()->get()->first();

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('tem_alteracoes', false)
        ->assertJsonPath('itens.0.alteracao', null)
        ->assertJsonPath('itens.0.embalagem.id', $novaEmb->id)
        ->assertJsonPath('itens.0.embalagem.quantidade', 10);
});

it('sinaliza embalagem_alterada quando o pacote escolhido some de fato', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct(); // pacote default: quantidade 10
    $produto = $catalogo['produto'];
    adicionar($this, $produto, $catalogo['quantidades']->first(), 2);

    // edição troca os pacotes: 10 não existe mais
    recriarEmbalagens($produto, $catalogo['tipo']->id, [
        ['price' => 30.0, 'quantidade' => 20],
        ['price' => 40.0, 'quantidade' => 30],
    ]);
    $fallback = $produto->Quantidades()->get()->first();

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('tem_alteracoes', true)
        ->assertJsonPath('itens.0.alteracao.tipo', 'embalagem_alterada')
        ->assertJsonPath('itens.0.alteracao.embalagem_anterior.quantidade', 10)
        ->assertJsonPath('itens.0.embalagem.id', $fallback->id)
        ->assertJsonCount(2, 'itens.0.alteracao.available_quantidades');
});

it('GET é read-only — não grava a cura nem some a sinalização entre leituras', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];
    adicionar($this, $produto, $catalogo['quantidades']->first(), 2);

    $idOriginal = CarrinhoItem::first()->quantidade_produto_id;

    recriarEmbalagens($produto, $catalogo['tipo']->id, [
        ['price' => 30.0, 'quantidade' => 20],
    ]);

    // dois GETs: o sinal continua grudado e o banco não muda
    $this->getJson('/api/carrinhos')->assertOk()->assertJsonPath('tem_alteracoes', true);
    $this->getJson('/api/carrinhos')->assertOk()->assertJsonPath('tem_alteracoes', true);

    expect(CarrinhoItem::first()->quantidade_produto_id)->toBe($idOriginal);
});

it('oculta produto morto da visão sem apagá-lo no GET', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $produto = $catalogo['produto'];
    adicionar($this, $produto, $catalogo['quantidades']->first(), 2);

    $produto->update(['status_id' => 2]);

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonCount(0, 'itens')
        ->assertJsonPath('totais.itens_count', 0);

    // read-only: a linha continua no banco
    expect(CarrinhoItem::count())->toBe(1);
});

it('poda a linha de produto morto numa escrita seguinte', function () {
    actingAsCliente();
    $morto = makeCatalogProduct();
    adicionar($this, $morto['produto'], $morto['quantidades']->first(), 2);
    $morto['produto']->update(['status_id' => 2]);

    // escreve outro produto → persist poda a linha morta
    $vivo = makeCatalogProduct();
    adicionar($this, $vivo['produto'], $vivo['quantidades']->first(), 1);

    expect(CarrinhoItem::where('produto_id', $morto['produto']->id)->count())->toBe(0);
    expect(CarrinhoItem::where('produto_id', $vivo['produto']->id)->count())->toBe(1);
});

it('mostra preço vivo sem flag quando só o preço muda', function () {
    actingAsCliente();
    $catalogo = makeCatalogProduct();
    $embalagem = $catalogo['quantidades']->first();
    adicionar($this, $catalogo['produto'], $embalagem, 3);

    // preço atualizado na MESMA embalagem (id estável)
    $embalagem->update(['price' => 77.5]);

    $this->getJson('/api/carrinhos')
        ->assertOk()
        ->assertJsonPath('itens.0.alteracao', null)
        ->assertJsonPath('itens.0.embalagem.price', 77.5)
        ->assertJsonPath('totais.subtotal', round(77.5 * 3, 2));
});
