<?php

use App\Models\Produto;
use App\Models\QuantidadeProduto;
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
        'cartela' => QuantidadeTipo::query()->firstOrCreate(['slug' => 'cartela-com-unidades'], [
            'title' => 'Cartela com unidades', 'template' => 'cartela com 1 unidade', 'template_plural' => 'cartela com {n} unidades',
        ]),
        'pares' => QuantidadeTipo::query()->firstOrCreate(['slug' => 'embalagem-com-pares'], [
            'title' => 'Embalagem com pares', 'template' => 'embalagem com 1 par', 'template_plural' => 'embalagem com {n} pares',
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

function chaveDo(int $quantidade, string $unidade = 'un', string $nome = 'pacote'): string
{
    return "$quantidade-$unidade".($quantidade > 1 ? "-$nome" : '');
}

it('agrupa pela quantidade efetiva e o que ela conta, não pelo tipo: "Unidade" e "Embalagem com 1 unidade" são "1 un."; o par fica à parte', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);
    $b = produtoComPrecos('B', [['embalagem', 1, 12, null]]);
    $c = produtoComPrecos('C', [['pares', 1, 18, null]]);
    $ids = [$a->id, $b->id, $c->id];

    $this->postJson('/api/produtos/precos/previas', ['ids' => $ids])
        ->assertOk()
        ->assertJsonPath('grupos', [
            ['chave' => chaveDo(1), 'label' => '1 un.', 'produtos' => 2, 'com_riscado' => 0],
            ['chave' => chaveDo(1, 'par'), 'label' => '1 par', 'produtos' => 1, 'com_riscado' => 0],
        ]);

    $this->postJson('/api/produtos/precos/alteracoes', ['ids' => $ids, 'embalagem' => chaveDo(1), 'preco' => 15, 'esperado' => 2])
        ->assertOk();
    expect(precoDe($a, 1))->toBe([15.0, null])
        ->and(precoDe($b, 1))->toBe([15.0, null])
        ->and(precoDe($c, 1))->toBe([18.0, null]);
});

it('acima de 1, cartela e pacote da mesma quantidade são grupos diferentes', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['embalagem', 10, 50, null]]);
    $b = produtoComPrecos('B', [['cartela', 10, 30, null]]);
    $ids = [$a->id, $b->id];

    $this->postJson('/api/produtos/precos/previas', ['ids' => $ids])
        ->assertOk()
        ->assertJsonPath('grupos.*.chave', [chaveDo(10), chaveDo(10, 'un', 'cartela')])
        ->assertJsonPath('grupos.*.label', ['Pacote 10 un.', 'Cartela 10 un.']);

    $this->postJson('/api/produtos/precos/alteracoes', ['ids' => $ids, 'embalagem' => chaveDo(10, 'un', 'cartela'), 'preco' => 25, 'esperado' => 1])
        ->assertOk();
    expect(precoDe($a, 10))->toBe([50.0, null])
        ->and(precoDe($b, 10))->toBe([25.0, null]);
});

it('só embalagens vivas de Produto entram: a apagada e a de outro tipo de dono ficam de fora', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null], ['unidade', 10, 90, null]]);
    $a->quantidades()->where('quantidade', 10)->first()->delete();
    QuantidadeProduto::query()->forceCreate([
        'produto_id' => $a->id, 'produto_type' => 'App\\Models\\PedidoProduto',
        'quantidade_tipo_id' => tiposDeEmbalagem()['unidade']->id, 'quantidade' => 50, 'price' => 400,
    ]);

    $this->postJson('/api/produtos/precos/previas', ['ids' => [$a->id]])
        ->assertOk()
        ->assertJsonPath('grupos.*.chave', [chaveDo(1)]);
});

it('define o preço de um grupo de embalagem: só ele muda, e quem não tem a embalagem fica de fora', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null], ['embalagem', 5, 40, null]]);
    $b = produtoComPrecos('B', [['unidade', 1, 20, 25]]);
    $c = produtoComPrecos('C', [['embalagem', 5, 45, null]]);
    $corpo = ['ids' => [$a->id, $b->id, $c->id], 'embalagem' => chaveDo(1), 'preco' => 15];

    $this->postJson('/api/produtos/precos/previas', ['ids' => [$a->id, $b->id, $c->id]])
        ->assertOk()
        ->assertJsonPath('selecionados', 3)
        ->assertJsonPath('grupos', [
            ['chave' => chaveDo(1), 'label' => '1 un.', 'produtos' => 2, 'com_riscado' => 1],
            ['chave' => chaveDo(5), 'label' => 'Pacote 5 un.', 'produtos' => 2, 'com_riscado' => 0],
        ]);

    $this->postJson('/api/produtos/precos/previas', $corpo)
        ->assertOk()
        ->assertJsonPath('alterar', 2)
        ->assertJsonPath('fora', ['sem_embalagem' => 1, 'sem_mudanca' => 0])
        ->assertJsonPath('itens.0.title', 'A')
        ->assertJsonPath('itens.1.riscado_antes', 25)
        ->assertJsonPath('itens.1.riscado_depois', null);

    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 2])
        ->assertOk()
        ->assertJson(['message' => '2 produtos com o preço alterado', 'alterados' => 2]);

    expect(precoDe($a, 1))->toBe([15.0, null])
        ->and(precoDe($a, 5))->toBe([40.0, null])
        ->and(precoDe($b, 1))->toBe([15.0, null])
        ->and(precoDe($c, 5))->toBe([45.0, null]);

    $lote = DB::table('alteracoes_precos')->sole();
    expect($lote->produtos)->toBe(2);
    expect(DB::table('alteracoes_precos_itens')->where('alteracao_preco_id', $lote->id)->orderBy('price_antes')->get()
        ->map(fn ($i) => [(float) $i->price_antes, $i->prev_price_antes === null ? null : (float) $i->prev_price_antes, (float) $i->price_depois])->all())
        ->toBe([[10.0, null, 15.0], [20.0, 25.0, 15.0]]);
});

it('promocional: grava o preço antigo digitado como riscado em todos', function () {
    actingAsAdmin();
    $semRiscado = produtoComPrecos('Sem riscado', [['unidade', 1, 20, null]]);
    $comRiscado = produtoComPrecos('Com riscado', [['unidade', 1, 18, 40]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$semRiscado->id, $comRiscado->id], 'embalagem' => chaveDo(1), 'preco' => 15.9, 'prev_price' => 29.9, 'esperado' => 2,
    ])->assertOk();

    expect(precoDe($semRiscado, 1))->toBe([15.9, 29.9])
        ->and(precoDe($comRiscado, 1))->toBe([15.9, 29.9]);
    expect((bool) DB::table('alteracoes_precos')->value('riscado'))->toBeTrue();
});

it('não promocional: apaga o riscado de quem tinha, e quem já está igual fica de fora', function () {
    actingAsAdmin();
    $comRiscado = produtoComPrecos('Com riscado', [['unidade', 1, 15, 20]]);
    $igual = produtoComPrecos('Igual', [['unidade', 1, 15, null]]);
    $corpo = ['ids' => [$comRiscado->id, $igual->id], 'embalagem' => chaveDo(1), 'preco' => 15];

    $this->postJson('/api/produtos/precos/previas', $corpo)
        ->assertJsonPath('alterar', 1)
        ->assertJsonPath('fora.sem_mudanca', 1)
        ->assertJsonPath('itens.0.riscado_antes', 20)
        ->assertJsonPath('itens.0.riscado_depois', null);
    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 1])->assertOk();

    expect(precoDe($comRiscado, 1))->toBe([15.0, null])
        ->and(precoDe($igual, 1))->toBe([15.0, null]);
});

it('valida o preço e o preço antigo', function (array $campos, string $erro) {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);

    $this->postJson('/api/produtos/precos/alteracoes', ['ids' => [$a->id], 'embalagem' => chaveDo(1), 'esperado' => 1] + $campos)
        ->assertStatus(422)
        ->assertJsonValidationErrors([$erro]);
    expect(precoDe($a, 1))->toBe([10.0, null]);
})->with([
    'preço zero' => [['preco' => 0], 'preco'],
    'preço negativo' => [['preco' => -5], 'preco'],
    'acima do máximo da coluna' => [['preco' => 1000000], 'preco'],
    'antigo igual ao novo' => [['preco' => 15, 'prev_price' => 15], 'prev_price'],
    'antigo menor que o novo' => [['preco' => 15, 'prev_price' => 10], 'prev_price'],
    'antigo não numérico' => [['preco' => 15, 'prev_price' => 'x'], 'prev_price'],
]);

it('pagina a lista da prévia no servidor, 5 por página, por nome', function () {
    actingAsAdmin();
    $produtos = collect(range(1, 23))->map(fn ($i) => produtoComPrecos(sprintf('Faixa %02d', $i), [['unidade', 1, 10, null]]));
    $corpo = ['ids' => $produtos->pluck('id')->all(), 'embalagem' => chaveDo(1), 'preco' => 12];

    $this->postJson('/api/produtos/precos/previas', $corpo)
        ->assertJsonPath('alterar', 23)
        ->assertJsonPath('paginacao', ['pagina' => 1, 'ultima_pagina' => 5, 'por_pagina' => 5, 'total' => 23])
        ->assertJsonCount(5, 'itens')
        ->assertJsonPath('itens.0.title', 'Faixa 01');
    $this->postJson('/api/produtos/precos/previas', $corpo + ['pagina' => 5])
        ->assertJsonPath('paginacao.pagina', 5)
        ->assertJsonCount(3, 'itens')
        ->assertJsonPath('itens.0.title', 'Faixa 21');
    // Ordem alfabética sem diferenciar maiúsculas nem acento.
    $kit = produtoComPrecos('Faixa Kit', [['unidade', 1, 10, null]]);
    $de = produtoComPrecos('Faixa de tanque', [['unidade', 1, 10, null]]);
    $aguia = produtoComPrecos('Águia', [['unidade', 1, 10, null]]);
    $zebra = produtoComPrecos('Zebra', [['unidade', 1, 10, null]]);
    $this->postJson('/api/produtos/precos/previas', ['ids' => [$kit->id, $de->id, $aguia->id, $zebra->id]] + $corpo)
        ->assertJsonPath('itens.*.title', ['Águia', 'Faixa de tanque', 'Faixa Kit', 'Zebra']);
    // Página além da última: devolve a última.
    $this->postJson('/api/produtos/precos/previas', $corpo + ['pagina' => 9])->assertJsonPath('paginacao.pagina', 5);
});

it('responde 409 e não altera nada quando o esperado diverge da contagem do servidor', function () {
    actingAsAdmin();
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);
    $b = produtoComPrecos('B', [['unidade', 1, 20, null]]);

    $this->postJson('/api/produtos/precos/alteracoes', [
        'ids' => [$a->id, $b->id], 'embalagem' => chaveDo(1), 'preco' => 30, 'esperado' => 3,
    ])->assertStatus(409)->assertJsonPath('alterar', 2);

    expect(precoDe($a, 1))->toBe([10.0, null])
        ->and(precoDe($b, 1))->toBe([20.0, null])
        ->and(DB::table('alteracoes_precos')->count())->toBe(0);
});

it('com todos=1 pega todos os produtos do filtro, além da página da listagem', function () {
    actingAsAdmin();
    $faixas = collect(range(1, 15))->map(fn ($i) => produtoComPrecos("Faixa $i", [['unidade', 1, 10, null]]));
    $outro = produtoComPrecos('Emblema', [['unidade', 1, 10, null]]);
    $corpo = ['todos' => true, 'search' => 'Faixa', 'embalagem' => chaveDo(1), 'preco' => 12];

    $this->postJson('/api/produtos/precos/previas', $corpo)->assertJsonPath('alterar', 15);
    $this->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 15])->assertOk()->assertJsonPath('alterados', 15);

    expect($faixas->map(fn ($p) => precoDe($p, 1)[0])->unique()->all())->toBe([12.0])
        ->and(precoDe($outro, 1))->toBe([10.0, null]);
});

it('é só para admin', function () {
    $a = produtoComPrecos('A', [['unidade', 1, 10, null]]);
    $corpo = ['ids' => [$a->id], 'embalagem' => chaveDo(1), 'preco' => 5, 'esperado' => 1];

    $this->postJson('/api/produtos/precos/alteracoes', $corpo)->assertUnauthorized();

    actingAsCliente();
    $this->postJson('/api/produtos/precos/previas', $corpo)->assertForbidden();
    $this->postJson('/api/produtos/precos/alteracoes', $corpo)->assertForbidden();
    expect(precoDe($a, 1))->toBe([10.0, null]);
});

// Criar a embalagem em quem não tem (só em quem vende a de 1).
function selecaoParaCriar(): array
{
    $tem = produtoComPrecos('Tem', [['unidade', 1, 10, null], ['embalagem', 10, 90, null]]);
    $falta = produtoComPrecos('Falta', [['unidade', 1, 10, null]]);
    $outra = produtoComPrecos('Outra', [['unidade', 1, 10, null], ['embalagem', 5, 45, null]]);
    $kit = produtoComPrecos('Kit', [['embalagem', 24, 250, null]]);

    return [$tem, $falta, $outra, $kit, ['ids' => [$tem->id, $falta->id, $outra->id, $kit->id], 'embalagem' => '10-un-pacote', 'preco' => 80]];
}

it('com a opção desligada não cria nada, só diz quantos podem ganhar', function () {
    [, $falta, , , $corpo] = selecaoParaCriar();
    $admin = User::factory()->create(['tipo_id' => 1]);

    $this->actingAs($admin)->postJson('/api/produtos/precos/previas', $corpo)->assertOk()
        ->assertJson(['alterar' => 1, 'criar' => 0, 'podem_criar' => 2, 'fora' => ['sem_embalagem' => 3]]);
    $this->actingAs($admin)->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 1])->assertOk();
    expect($falta->quantidades()->count())->toBe(1);
});

it('cria nos que não têm, deixa de fora o kit sem 1 un. e não duplica a existente', function () {
    [$tem, $falta, $outra, $kit, $corpo] = selecaoParaCriar();
    $admin = User::factory()->create(['tipo_id' => 1]);
    $corpo['criar'] = true;

    $this->actingAs($admin)->postJson('/api/produtos/precos/previas', $corpo)->assertOk()
        ->assertJson(['alterar' => 3, 'criar' => 2, 'criar_com_outra' => 1, 'fora' => ['sem_unidade' => 1, 'sem_embalagem' => 0]]);
    $this->actingAs($admin)->postJson('/api/produtos/precos/alteracoes', $corpo + ['esperado' => 3, 'esperado_criar' => 2])
        ->assertOk()->assertJson(['criados' => 2]);

    expect($tem->quantidades()->count())->toBe(2)
        ->and($kit->quantidades()->count())->toBe(1)
        ->and($outra->quantidades()->count())->toBe(3);
    $nova = $falta->quantidades()->orderByDesc('id')->first();
    expect([(int) $nova->quantidade, (float) $nova->price])->toBe([10, 80.0])
        ->and($falta->quantidades()->orderBy('id')->first()->quantidade)->toEqual(1)
        ->and(DB::table('alteracoes_precos_itens')->whereNull('price_antes')->count())->toBe(2);

    // De novo: nada a criar nem a mudar.
    $this->actingAs($admin)->postJson('/api/produtos/precos/previas', $corpo)->assertOk()->assertJson(['alterar' => 0, 'criar' => 0]);
});

it('409 se o que seria criado não é o que a prévia mostrou', function () {
    [, , , , $corpo] = selecaoParaCriar();

    $this->actingAs(User::factory()->create(['tipo_id' => 1]))
        ->postJson('/api/produtos/precos/alteracoes', $corpo + ['criar' => true, 'esperado' => 3])->assertStatus(409);
});
