<?php

use App\Models\Produto;
use App\Models\QuantidadeTipo;
use Illuminate\Support\Facades\DB;

// POST /api/produtos/precos/previas e /api/produtos/precos/alteracoes (#166): preço em massa no CMS.

function tiposDeEmbalagem(): array
{
    return [
        'unidade' => QuantidadeTipo::query()->firstOrCreate(['slug' => 'unidade'], ['title' => 'Unidade', 'template' => 'unidade']),
        'embalagem' => QuantidadeTipo::query()->firstOrCreate(['slug' => 'embalagem-com-unidades'], [
            'title' => 'Embalagem com unidades', 'template' => 'embalagem com 1 unidade', 'template_plural' => 'embalagem com {n} unidades',
        ]),
    ];
}

/** Produto com embalagens: [tipo, quantidade, preço, riscado]. */
function produtoComPrecos(string $titulo, array $embalagens): Produto
{
    $tipos = tiposDeEmbalagem();
    $produto = createCatalogProduto($titulo);
    foreach ($embalagens as [$tipo, $quantidade, $preco, $riscado]) {
        $produto->quantidades()->create([
            'quantidade_tipo_id' => $tipos[$tipo]->id, 'quantidade' => $quantidade, 'price' => $preco, 'prev_price' => $riscado,
        ]);
    }

    return $produto;
}

function precoDe(Produto $produto, int $quantidade): array
{
    $q = $produto->quantidades()->where('quantidade', $quantidade)->firstOrFail();

    return [(float) $q->price, $q->prev_price === null ? null : (float) $q->prev_price];
}

function chaveDo(string $tipo, int $quantidade): string
{
    return tiposDeEmbalagem()[$tipo]->id."-$quantidade";
}

it('define o preço de um grupo de embalagem: só ele muda, e quem não tem a embalagem fica de fora', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null], ['embalagem', 5, 40, null]]);
    $b = produtoComPrecos('B', [['unidade', 1, 20, null]]);
    $c = produtoComPrecos('C', [['embalagem', 5, 45, null]]);
    $corpo = ['ids' => [$a->id, $b->id, $c->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'definir', 'valor' => 15];

    $this->postJson('/api/produtos/precos/previas', ['ids' => [$a->id, $b->id, $c->id]])
        ->assertOk()
        ->assertJsonPath('selecionados', 3)
        ->assertJsonPath('grupos', [
            ['chave' => chaveDo('unidade', 1), 'label' => 'Unidade', 'produtos' => 2],
            ['chave' => chaveDo('embalagem', 5), 'label' => 'Embalagem com 5 unidades', 'produtos' => 2],
        ]);

    $this->postJson('/api/produtos/precos/previas', $corpo)
        ->assertOk()
        ->assertJsonPath('alterar', 2)
        ->assertJsonPath('fora.sem_embalagem', 1)
        // O de maior variação primeiro: B cai R$ 5, A sobe R$ 5 → empate; os dois aparecem.
        ->assertJsonCount(2, 'exemplos');

    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 2])
        ->assertOk()
        ->assertJson(['message' => '2 produtos com o preço alterado', 'alterados' => 2]);

    expect(precoDe($a, 1))->toBe([15.0, null])
        ->and(precoDe($a, 5))->toBe([40.0, null])
        ->and(precoDe($b, 1))->toBe([15.0, null])
        ->and(precoDe($c, 5))->toBe([45.0, null]);

    $lote = DB::table('alteracoes_precos')->sole();
    expect($lote->produtos)->toBe(2)->and($lote->modo)->toBe('definir');
    expect(DB::table('alteracoes_precos_itens')->where('alteracao_preco_id', $lote->id)->orderBy('price_antes')->get(['price_antes', 'price_depois'])
        ->map(fn ($i) => [(float) $i->price_antes, (float) $i->price_depois])->all())
        ->toBe([[10.0, 15.0], [20.0, 15.0]]);
});

it('± % em todas as embalagens mantém a proporção, com 2 casas', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 9.99, null], ['embalagem', 5, 39.9, null]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$a->id], 'embalagem' => 'todas', 'modo' => 'percentual', 'valor' => 10, 'esperado' => 1,
    ])->assertOk();

    expect(precoDe($a, 1))->toBe([10.99, null])
        ->and(precoDe($a, 5))->toBe([43.89, null]);
});

it('"todas as embalagens" só vale para o ± %', function (string $modo) {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);

    $this->postJson('/api/produtos/precos/previas', ['ids' => [$a->id], 'embalagem' => 'todas', 'modo' => $modo, 'valor' => 5])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['embalagem']);
})->with(['definir', 'valor']);

it('riscado marcado: grava o preço atual só onde o preço cai, e apaga o que ficaria ≤ ao novo onde sobe', function () {
    actingAsAdmin();
    $cai = produtoComPrecos('Cai', [['unidade', 1, 20, null]]);
    $sobe = produtoComPrecos('Sobe', [['unidade', 1, 10, 22]]);
    $sobeSemTocar = produtoComPrecos('Sobe com riscado maior', [['unidade', 1, 10, 30]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$cai->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'definir', 'valor' => 15, 'riscado' => true, 'esperado' => 1,
    ])->assertOk();
    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$sobe->id, $sobeSemTocar->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'definir', 'valor' => 25, 'riscado' => true, 'esperado' => 2,
    ])->assertOk();

    expect(precoDe($cai, 1))->toBe([15.0, 20.0])
        ->and(precoDe($sobe, 1))->toBe([25.0, null])      // nunca "de R$ 22 por R$ 25"
        ->and(precoDe($sobeSemTocar, 1))->toBe([25.0, 30.0]);
});

it('riscado desmarcado: mantém o riscado maior que o novo preço e apaga o que ficaria ≤', function () {
    actingAsAdmin();
    $mantem = produtoComPrecos('Mantém', [['unidade', 1, 20, 16]]);
    $apaga = produtoComPrecos('Apaga', [['unidade', 1, 20, 15]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$mantem->id, $apaga->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'valor', 'valor' => -5, 'riscado' => false, 'esperado' => 2,
    ])->assertOk();

    expect(precoDe($mantem, 1))->toBe([15.0, 16.0])
        ->and(precoDe($apaga, 1))->toBe([15.0, null]);
});

it('quem ficaria com preço ≤ 0 fica de fora, com o motivo', function () {
    actingAsAdmin();
    $barato = produtoComPrecos('Barato', [['unidade', 1, 10, null]]);
    $caro = produtoComPrecos('Caro', [['unidade', 1, 20, null]]);
    $corpo = ['ids' => [$barato->id, $caro->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'valor', 'valor' => -10];

    $this->postJson('/api/produtos/precos/previas', $corpo)
        ->assertOk()
        ->assertJsonPath('alterar', 1)
        ->assertJsonPath('fora.nao_positivo', 1)
        ->assertJsonPath('exemplos.0.title', 'Caro')
        ->assertJsonPath('exemplos.0.depois', 10);

    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 1])->assertOk();

    expect(precoDe($barato, 1))->toBe([10.0, null])
        ->and(precoDe($caro, 1))->toBe([10.0, null]);
});

it('responde 409 e não altera nada quando o esperado diverge da contagem do servidor', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);
    $b = produtoComPrecos('B', [['unidade', 1, 20, null]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$a->id, $b->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'percentual', 'valor' => 50, 'esperado' => 3,
    ])->assertStatus(409)->assertJsonPath('alterar', 2);

    expect(precoDe($a, 1))->toBe([10.0, null])
        ->and(precoDe($b, 1))->toBe([20.0, null])
        ->and(DB::table('alteracoes_precos')->count())->toBe(0);
});

it('com todos=1 pega todos os produtos do filtro, além da página da listagem', function () {
    actingAsAdmin();
    $faixas = collect(range(1, 15))->map(fn ($i) => produtoComPrecos("Faixa $i", [['unidade', 1, 10, null]]));
    $outro = produtoComPrecos('Emblema', [['unidade', 1, 10, null]]);
    $corpo = ['todos' => true, 'search' => 'Faixa', 'embalagem' => chaveDo('unidade', 1), 'modo' => 'definir', 'valor' => 12];

    $this->postJson('/api/produtos/precos/previas', $corpo)->assertJsonPath('alterar', 15)->assertJsonCount(5, 'exemplos');
    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 15])->assertOk()->assertJsonPath('alterados', 15);

    expect($faixas->map(fn ($p) => precoDe($p, 1)[0])->unique()->all())->toBe([12.0])
        ->and(precoDe($outro, 1))->toBe([10.0, null]);
});

it('é só para admin', function () {
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);
    $corpo = ['ids' => [$a->id], 'embalagem' => chaveDo('unidade', 1), 'modo' => 'definir', 'valor' => 5, 'esperado' => 1];

    $this->postJson('/api/produtos/precos/alteracoes', $corpo)->assertUnauthorized();

    actingAsCliente();
    $this->postJson('/api/produtos/precos/previas', $corpo)->assertForbidden();
    $this->postJson('/api/produtos/precos/alteracoes', $corpo)->assertForbidden();
    expect(precoDe($a, 1))->toBe([10.0, null]);
});
