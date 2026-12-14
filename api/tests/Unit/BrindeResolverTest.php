<?php

use App\Models\Produto;
use App\Services\Brinde\BrindeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function linhaCarrinho(Produto $produto, float $price, int $quantidade): array
{
    return [
        'produto' => $produto,
        'quantidade' => $quantidade,
        'price' => $price,
        'categoria_id' => $produto->categoria_id,
    ];
}

// ---------------------------------------------------------------------------
// Gatilhos
// ---------------------------------------------------------------------------

it('valor_total_atingido_concede_o_brinde', function () {
    $brinde = createBrinde(['condicao_valor' => 250]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 300.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($brinde->id)
        ->and($resultado['ganho']->quantidade)->toBe(1);
});

it('valor_total_abaixo_da_meta_nao_concede_mas_devolve_hint_com_falta', function () {
    createBrinde(['condicao_valor' => 250]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull()
        ->and((float) $resultado['proximo']['falta'])->toBe(50.0);
});

it('valor_categoria_soma_apenas_itens_da_categoria_gatilho', function () {
    $catX = makeCatalogProduct(['categoria_title' => 'Categoria X', 'quantidades' => [['prev_price' => null, 'price' => 40.0, 'quantidade' => 1]]]);
    $catY = makeCatalogProduct(['categoria_title' => 'Categoria Y', 'quantidades' => [['prev_price' => null, 'price' => 45.0, 'quantidade' => 1]]]);
    $brindeProduto = makeCatalogProduct()['produto'];

    $brinde = createBrinde([
        'condicao_tipo' => 'valor_categoria',
        'condicao_categoria_id' => $catX['categoria']->id,
        'condicao_valor' => 100,
        'brinde_produto_id' => $brindeProduto->id,
    ]);

    $abaixoDaMeta = collect([
        linhaCarrinho($catX['produto'], 40.0, 2), // 80 em X
        linhaCarrinho($catY['produto'], 45.0, 2), // 90 em Y (ignorado)
    ]);
    expect(app(BrindeResolver::class)->avaliar($abaixoDaMeta, 170.0, null)['ganho'])->toBeNull();

    $atingeAMeta = collect([
        linhaCarrinho($catX['produto'], 60.0, 2), // 120 em X
        linhaCarrinho($catY['produto'], 45.0, 2),
    ]);
    expect(app(BrindeResolver::class)->avaliar($atingeAMeta, 210.0, null)['ganho']->brinde->id)->toBe($brinde->id);
});

it('valor_categoria_vale_para_a_subarvore_e_para_a_subcategoria_de_origem_do_finalizar', function () {
    $pai = createTipo('protetores');
    $sub = createTipo('protetor-biz', 'Protetor Biz', $pai);
    $doPai = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 60.0, 'quantidade' => 1]]])['produto'];
    $daSub = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 60.0, 'quantidade' => 1]]])['produto'];
    $doPai->update(['categoria_id' => $pai->id]);
    $daSub->update(['categoria_id' => $sub->id]);
    $noPai = createBrinde(['condicao_tipo' => 'valor_categoria', 'condicao_categoria_id' => $pai->id, 'condicao_valor' => 100]);

    // regra no pai conta o produto da subcategoria (antes só o categoria_id exato)
    expect(app(BrindeResolver::class)->avaliar(collect([linhaCarrinho($doPai, 60.0, 1), linhaCarrinho($daSub, 60.0, 1)]), 120.0, null)['ganho']->brinde->id)->toBe($noPai->id);

    // regra na subcategoria segue valendo depois do --finalizar (produto movido ao pai, vínculo `legado`)
    $noPai->delete();
    $naSub = createBrinde(['condicao_tipo' => 'valor_categoria', 'condicao_categoria_id' => $sub->id, 'condicao_valor' => 100]);
    $daSub->update(['categoria_id' => $pai->id]);
    \Illuminate\Support\Facades\DB::table('categoria_produto')->insert(['categoria_id' => $sub->id, 'produto_id' => $daSub->id, 'origem' => 'legado', 'created_at' => now(), 'updated_at' => now()]);
    $linhas = collect([linhaCarrinho($daSub->fresh(), 60.0, 2), linhaCarrinho($doPai, 60.0, 1)]);
    expect(app(BrindeResolver::class)->avaliar($linhas, 180.0, null)['ganho']->brinde->id)->toBe($naSub->id);
    // só 60 do produto do pai não bate a meta da subcategoria
    expect(app(BrindeResolver::class)->avaliar(collect([linhaCarrinho($doPai, 60.0, 2)]), 120.0, null)['ganho'])->toBeNull();
});

it('produto_gatilho_exige_quantidade_minima', function () {
    $produtoP = makeCatalogProduct()['produto'];
    $brindeProduto = makeCatalogProduct()['produto'];

    $brinde = createBrinde([
        'condicao_tipo' => 'produto_gatilho',
        'condicao_produto_id' => $produtoP->id,
        'condicao_quantidade' => 3,
        'condicao_valor' => null,
        'brinde_produto_id' => $brindeProduto->id,
    ]);

    $poucaQuantidade = collect([linhaCarrinho($produtoP, 10.0, 2)]);
    expect(app(BrindeResolver::class)->avaliar($poucaQuantidade, 20.0, null)['ganho'])->toBeNull();

    $quantidadeSuficiente = collect([linhaCarrinho($produtoP, 10.0, 3)]);
    expect(app(BrindeResolver::class)->avaliar($quantidadeSuficiente, 30.0, null)['ganho']->brinde->id)->toBe($brinde->id);
});

it('escala_binaria_nao_multiplica_com_o_volume', function () {
    createBrinde(['condicao_valor' => 250, 'brinde_quantidade' => 1]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 600.0, null);

    expect($resultado['ganho']->quantidade)->toBe(1);
});

// ---------------------------------------------------------------------------
// Conflito (D3)
// ---------------------------------------------------------------------------

it('conflito_vence_a_maior_prioridade', function () {
    createBrinde(['condicao_valor' => 100, 'prioridade' => 1, 'nome' => 'Baixa prioridade']);
    $alta = createBrinde(['condicao_valor' => 100, 'prioridade' => 5, 'nome' => 'Alta prioridade']);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($alta->id);
});

it('empate_de_prioridade_vence_o_brinde_de_maior_valor', function () {
    $produtoBarato = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]])['produto'];
    $produtoCaro = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 30.0, 'quantidade' => 1]]])['produto'];

    createBrinde(['condicao_valor' => 100, 'prioridade' => 5, 'brinde_produto_id' => $produtoBarato->id]);
    $caro = createBrinde(['condicao_valor' => 100, 'prioridade' => 5, 'brinde_produto_id' => $produtoCaro->id]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($caro->id);
});

it('empate_de_prioridade_e_valor_vence_o_menor_id', function () {
    $produto = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 10.0, 'quantidade' => 1]]])['produto'];

    $primeiro = createBrinde(['condicao_valor' => 100, 'prioridade' => 5, 'brinde_produto_id' => $produto->id]);
    createBrinde(['condicao_valor' => 100, 'prioridade' => 5, 'brinde_produto_id' => $produto->id]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($primeiro->id);
});

// ---------------------------------------------------------------------------
// Elegibilidade (D4 / vigência / público)
// ---------------------------------------------------------------------------

it('regra_inativa_ou_expirada_nao_concede', function () {
    createBrinde(['condicao_valor' => 100, 'ativo' => false]);
    createBrinde(['condicao_valor' => 100, 'validade' => today('America/Sao_Paulo')->subDay()->toDateString()]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull();
});

it('produto_brinde_soft_deleted_desliga_a_regra_em_silencio', function () {
    $produto = makeCatalogProduct()['produto'];
    createBrinde(['condicao_valor' => 100, 'brinde_produto_id' => $produto->id]);
    $produto->delete();

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull();
});

it('produto_brinde_sem_embalagem_viva_desliga_a_regra_em_silencio', function () {
    $produtoSemEmbalagem = makeCatalogProduct(['quantidades' => []])['produto'];
    createBrinde(['condicao_valor' => 100, 'brinde_produto_id' => $produtoSemEmbalagem->id]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull();
});

it('produto_brinde_de_categoria_inativa_desliga_a_regra', function () {
    $catalog = makeCatalogProduct();
    createBrinde(['condicao_valor' => 100, 'brinde_produto_id' => $catalog['produto']->id]);
    $catalog['categoria']->update(['status_id' => 2]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull();
});

it('guest_nao_ve_regra_de_publico_logado', function () {
    createBrinde(['condicao_valor' => 100, 'publico' => 'logado']);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, null);

    expect($resultado['ganho'])->toBeNull();
});

it('logado_nao_ve_regra_de_publico_convidado', function () {
    $cliente = createCliente();
    createBrinde(['condicao_valor' => 100, 'publico' => 'convidado']);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 200.0, $cliente);

    expect($resultado['ganho'])->toBeNull();
});

it('regra_ambos_vale_para_guest_e_para_logado', function () {
    $cliente = createCliente();
    $brinde = createBrinde(['condicao_valor' => 100, 'publico' => 'ambos']);

    expect(app(BrindeResolver::class)->avaliar(collect([]), 200.0, null)['ganho']->brinde->id)->toBe($brinde->id)
        ->and(app(BrindeResolver::class)->avaliar(collect([]), 200.0, $cliente)['ganho']->brinde->id)->toBe($brinde->id);
});

// ---------------------------------------------------------------------------
// Hint "próximo brinde" (D1)
// ---------------------------------------------------------------------------

it('hint_proximo_brinde_escolhe_a_menor_falta', function () {
    createBrinde(['condicao_valor' => 200, 'nome' => 'Meta 200']);
    createBrinde(['condicao_valor' => 500, 'nome' => 'Meta 500']);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 150.0, null);

    expect((float) $resultado['proximo']['meta'])->toBe(200.0)
        ->and((float) $resultado['proximo']['falta'])->toBe(50.0);
});

it('hint_nao_sugere_regra_que_perderia_para_a_vencedora (#117)', function () {
    $a = createBrinde(['condicao_valor' => 100, 'nome' => 'A', 'prioridade' => 10]);
    createBrinde(['condicao_valor' => 300, 'nome' => 'B', 'prioridade' => 0]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 150.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($a->id)
        ->and($resultado['proximo'])->toBeNull();
});

it('hint_sem_vencedora_continua_sugerindo_a_menor_falta (#117)', function () {
    createBrinde(['condicao_valor' => 300, 'nome' => 'B', 'prioridade' => 0]);

    expect((float) app(BrindeResolver::class)->avaliar(collect([]), 150.0, null)['proximo']['meta'])->toBe(300.0);
});

it('hint_ignora_regra_ja_batida', function () {
    $meta200 = createBrinde(['condicao_valor' => 200, 'nome' => 'Meta 200']);
    // Prioridade maior: ao bater, ganharia da Meta 200 — por isso vale como dica.
    createBrinde(['condicao_valor' => 500, 'nome' => 'Meta 500', 'prioridade' => 1]);

    $resultado = app(BrindeResolver::class)->avaliar(collect([]), 250.0, null);

    expect($resultado['ganho']->brinde->id)->toBe($meta200->id)
        ->and((float) $resultado['proximo']['meta'])->toBe(500.0)
        ->and((float) $resultado['proximo']['falta'])->toBe(250.0);
});
