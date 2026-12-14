<?php

use App\Models\Carrinho;
use App\Models\Categoria;
use App\Models\Produto;
use App\Models\Recomendacao;
use App\Services\Recomendacao\JanelaRecomendacao;
use App\Services\Recomendacao\RecomendacaoRanker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function avaliarCarrinho(array $cartIds, $produtosCarrinho, ?JanelaRecomendacao $janela = null, int $teto = 4, int $supressaoK = 3, int $pesoCategoria = 1)
{
    $janela ??= JanelaRecomendacao::paraConvidado('device-teste');

    return app(RecomendacaoRanker::class)->avaliar(
        $cartIds,
        collect($produtosCarrinho),
        Recomendacao::ativas()->get(),
        $janela,
        $teto,
        $supressaoK,
        $pesoCategoria,
    );
}

it('regra produto gatilho no carrinho entra no pool', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$x->id], [$x]);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y->id]);
});

it('regra categoria gatilho casa qualquer item da categoria', function () {
    $cartItem = createCatalogProduto('Item Carrinho');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $cartItem->categoria_id, 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$cartItem->id], [$cartItem]);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y->id]);
});

it('regra global entra mesmo sem casar carrinho', function () {
    $cartItem = createCatalogProduto('Item Carrinho');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$cartItem->id], [$cartItem]);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y->id]);
});

it('pool vazio quando nenhuma regra casa e sem global', function () {
    $cartItem = createCatalogProduto('Item Carrinho');
    $outroGatilho = createCatalogProduto('Outro Gatilho');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $outroGatilho->id, 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$cartItem->id], [$cartItem]);

    expect($resultado->servidas)->toBeEmpty();
});

it('exclui produto ja no carrinho', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$x->id, $y->id], [$x, $y]);

    expect($resultado->servidas)->toBeEmpty();
});

it('exclui produto recomendado indisponivel do catalogo', function () {
    $x = createCatalogProduto('X');

    $ySoftDeleted = comEmbalagem(createCatalogProduto('Y Soft Deleted'));
    $ySoftDeleted->delete();

    $yInativo = comEmbalagem(createCatalogProduto('Y Inativo'));
    $yInativo->update(['status_id' => 2]);

    $categoriaInativa = Categoria::query()->create(['title' => 'Categoria Inativa', 'slug' => uniqid('inativa-'), 'status_id' => 2]);
    $yCategoriaInativa = comEmbalagem(Produto::query()->create(['title' => 'Y Categoria Inativa', 'status_id' => 1, 'categoria_id' => $categoriaInativa->id]));

    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $ySoftDeleted->id]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $yInativo->id]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $yCategoriaInativa->id]);

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 10);

    expect($resultado->servidas)->toBeEmpty();
});

it('rank prioriza maior similaridade', function () {
    $filtro = createFiltro('tema', 'Tema');
    $vermelho = createOpcao($filtro, 'vermelho', 'Vermelho');
    $azul = createOpcao($filtro, 'azul', 'Azul');

    $x = createCatalogProduto('X', [$vermelho->id, $azul->id]);
    $y1 = comEmbalagem(createCatalogProduto('Y1 Similar', [$vermelho->id, $azul->id]));

    $categoriaDistante = Categoria::query()->create(['title' => 'Categoria Distante', 'slug' => uniqid('distante-'), 'status_id' => 1]);
    $y2 = comEmbalagem(Produto::query()->create(['title' => 'Y2 Distante', 'status_id' => 1, 'categoria_id' => $categoriaDistante->id]));

    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y1->id]);
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y2->id]);

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 10);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y1->id, $y2->id]);
});

it('rank desempata por forca do gatilho', function () {
    $x = createCatalogProduto('X');
    $yProduto = comEmbalagem(createCatalogProduto('Y Produto Gatilho'));
    $yCategoria = comEmbalagem(createCatalogProduto('Y Categoria Gatilho'));
    $yGlobal = comEmbalagem(createCatalogProduto('Y Global'));

    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $yProduto->id]);
    createRecomendacao(['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $x->categoria_id, 'produto_recomendado_id' => $yCategoria->id]);
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $yGlobal->id]);

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 10);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$yProduto->id, $yCategoria->id, $yGlobal->id]);
});

it('rank desempata final por prioridade', function () {
    $x = createCatalogProduto('X');
    $y1 = comEmbalagem(createCatalogProduto('Y1 Baixa Prioridade'));
    $y2 = comEmbalagem(createCatalogProduto('Y2 Alta Prioridade'));

    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y1->id, 'prioridade' => 1]);
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y2->id, 'prioridade' => 5]);

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 10);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y2->id, $y1->id]);
});

it('saida respeita teto n', function () {
    $x = createCatalogProduto('X');
    collect(range(1, 6))->each(function (int $i) {
        $y = comEmbalagem(createCatalogProduto("Y{$i}"));
        createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y->id]);
    });

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 4);

    expect($resultado->servidas)->toHaveCount(4);
});

it('dedup mesmo produto recomendado por duas regras mantem melhor rank', function () {
    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y'));

    createRecomendacao(['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $x->categoria_id, 'produto_recomendado_id' => $y->id]);
    $regraProduto = createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    $resultado = avaliarCarrinho([$x->id], [$x], teto: 10);

    expect($resultado->servidas)->toHaveCount(1);
    expect($resultado->servidas->first()->id)->toBe($regraProduto->id);
});

it('rotacao deterministica mesmo carrinho e janela gera mesma ordem', function () {
    $x = createCatalogProduto('X');
    collect(range(1, 5))->each(function (int $i) {
        $y = comEmbalagem(createCatalogProduto("Y{$i}"));
        createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $y->id]);
    });

    $janela = JanelaRecomendacao::paraConvidado('device-deterministico');
    $r1 = avaliarCarrinho([$x->id], [$x], $janela, teto: 10);
    $r2 = avaliarCarrinho([$x->id], [$x], $janela, teto: 10);

    expect($r1->servidas->pluck('produto_recomendado_id')->all())
        ->toBe($r2->servidas->pluck('produto_recomendado_id')->all());
});

it('rotacao muda quando carrinho muda', function () {
    $janela = JanelaRecomendacao::paraConvidado('device-rotacao');

    expect($janela->seedPara([1, 2]))->not->toBe($janela->seedPara([3, 4]));
});

it('supressao remove produto com K vista sem conversao na janela', function () {
    $cliente = createCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y Suprimido'));
    $proximo = comEmbalagem(createCatalogProduto('Proximo Da Fila'));

    $regraY = createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id, 'prioridade' => 5]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $proximo->id, 'prioridade' => 1]);

    collect(range(1, 3))->each(fn () => seedRecomendacaoEvento('vista', [
        'recomendacao_id' => $regraY->id,
        'produto_recomendado_id' => $y->id,
        'carrinho_id' => $carrinho->id,
    ]));

    $janela = JanelaRecomendacao::paraCarrinho($carrinho->id);
    $resultado = avaliarCarrinho([$x->id], [$x], $janela, teto: 10);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$proximo->id]);
});

it('supressao nao dispara se houve conversao', function () {
    $cliente = createCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);

    $x = createCatalogProduto('X');
    $y = comEmbalagem(createCatalogProduto('Y Convertido'));

    $regraY = createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $y->id]);

    collect(range(1, 3))->each(fn () => seedRecomendacaoEvento('vista', [
        'recomendacao_id' => $regraY->id,
        'produto_recomendado_id' => $y->id,
        'carrinho_id' => $carrinho->id,
    ]));

    seedRecomendacaoEvento('conversao', [
        'recomendacao_id' => $regraY->id,
        'produto_recomendado_id' => $y->id,
        'carrinho_id' => $carrinho->id,
        'usuario_id' => $cliente->id,
    ]);

    $janela = JanelaRecomendacao::paraCarrinho($carrinho->id);
    $resultado = avaliarCarrinho([$x->id], [$x], $janela, teto: 10);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$y->id]);
});

it('regra categoria gatilho vale para a subárvore do nó (produto da subcategoria dispara a regra do pai)', function () {
    $pai = createTipo('protetores');
    $sub = createTipo('protetor-biz', 'Protetor Biz', $pai);
    $x = createCatalogProduto('X', [], $sub);
    $y = comEmbalagem(createCatalogProduto('Y', [], createTipo('capas')));
    createRecomendacao(['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $pai->id, 'produto_recomendado_id' => $y->id]);

    expect(avaliarCarrinho([$x->id], [$x])->servidas->pluck('produto_recomendado_id')->all())->toBe([$y->id]);
});

it('nao recomenda produto sem embalagem (#114)', function () {
    $x = createCatalogProduto('X');
    $semEmbalagem = createCatalogProduto('Sem Embalagem');
    $comEmbalagem = makeCatalogProduct(['title' => 'Com Embalagem'])['produto'];
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $semEmbalagem->id]);
    createRecomendacao(['gatilho_tipo' => 'produto', 'gatilho_produto_id' => $x->id, 'produto_recomendado_id' => $comEmbalagem->id]);

    $resultado = avaliarCarrinho([$x->id], [$x]);

    expect($resultado->servidas->pluck('produto_recomendado_id')->all())->toBe([$comEmbalagem->id]);
});
