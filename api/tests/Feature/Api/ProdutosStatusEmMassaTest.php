<?php

use App\Models\Produto;

// POST /api/produtos/ativacoes e /api/produtos/desativacoes (#97): ativar/desativar em massa no CMS.

it('desativa só os ids selecionados e responde quantos mudaram', function () {
    actingAsAdmin();
    [$a, $b, $c] = [createCatalogProduto('A'), createCatalogProduto('B'), createCatalogProduto('C')];

    $this->postJson('/api/produtos/desativacoes', ['ids' => [$a->id, $b->id]])
        ->assertOk()
        ->assertJson(['message' => '2 produtos desativados', 'total' => 2]);

    expect($a->fresh()->status_id)->toBe(2)
        ->and($b->fresh()->status_id)->toBe(2)
        ->and($c->fresh()->status_id)->toBe(1);
});

it('ativa e não conta quem já estava no status pedido', function () {
    actingAsAdmin();
    $inativo = createCatalogProduto('Inativo');
    $inativo->update(['status_id' => 2]);
    $ativo = createCatalogProduto('Ativo');

    $this->postJson('/api/produtos/ativacoes', ['ids' => [$inativo->id, $ativo->id]])
        ->assertOk()
        ->assertJson(['message' => '1 produto ativado', 'total' => 1]);

    expect($inativo->fresh()->status_id)->toBe(1);
});

it('com todos=1 aplica aos produtos do filtro atual (busca + categoria), e só a eles', function () {
    actingAsAdmin();
    $capacetes = createTipo('capacetes');
    $tanques = createTipo('tanques');
    $alvo1 = createCatalogProduto('Faixa Azul', [], $capacetes);
    $alvo2 = createCatalogProduto('Faixa Preta', [], $capacetes);
    $outraBusca = createCatalogProduto('Emblema', [], $capacetes);
    $outraCategoria = createCatalogProduto('Faixa Tanque', [], $tanques);

    $this->postJson('/api/produtos/desativacoes', [
        'todos' => true,
        'search' => 'Faixa',
        'categoria_no' => $capacetes->id,
    ])->assertOk()->assertJsonPath('total', 2);

    expect(Produto::where('status_id', 2)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$alvo1->id, $alvo2->id])->sort()->values()->all());
    expect($outraBusca->fresh()->status_id)->toBe(1)
        ->and($outraCategoria->fresh()->status_id)->toBe(1);
});

it('com todos=1 e busca pelo id ("cód. N"), pega só aquele produto', function () {
    actingAsAdmin();
    $alvo = createCatalogProduto('Kit Emblema');
    $outro = createCatalogProduto('Faixa Lateral');

    $this->postJson('/api/produtos/desativacoes', ['todos' => true, 'search' => "cód. {$alvo->id}"])
        ->assertOk()->assertJsonPath('total', 1);

    expect($alvo->fresh()->status_id)->toBe(2)
        ->and($outro->fresh()->status_id)->toBe(1);
});

it('valida os ids', function (array $corpo, string $campo) {
    actingAsAdmin();
    $apagado = createCatalogProduto('Apagado');
    $apagado->delete();
    $corpo = json_decode(str_replace('"APAGADO"', (string) $apagado->id, json_encode($corpo)), true);

    $this->postJson('/api/produtos/desativacoes', $corpo)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$campo]);
})->with([
    'sem ids nem todos' => [[], 'ids'],
    'ids não é lista' => [['ids' => 'x'], 'ids'],
    'id não numérico' => [['ids' => ['abc']], 'ids.0'],
    'id inexistente' => [['ids' => [999999]], 'ids.0'],
    'id repetido' => [['ids' => [1, 1]], 'ids.0'],
    'produto apagado' => [['ids' => ['APAGADO']], 'ids.0'],
]);

it('é só para admin', function () {
    $produto = createCatalogProduto('A');

    $this->postJson('/api/produtos/desativacoes', ['ids' => [$produto->id]])->assertUnauthorized();

    actingAsCliente();
    $this->postJson('/api/produtos/desativacoes', ['ids' => [$produto->id]])->assertForbidden();
    $this->postJson('/api/produtos/ativacoes', ['ids' => [$produto->id]])->assertForbidden();

    expect($produto->fresh()->status_id)->toBe(1);
});
