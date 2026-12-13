<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use App\Support\Variacoes;

// ADR 0022, fase 2: código próprio, variantes (versão + cor) e snapshot no pedido.

const VARIANTES_KIT = [
    ['versao' => 'KS', 'cor' => ['nome' => 'Vermelha', 'hex' => '#D92828']],
    ['versao' => 'ES', 'cor' => ['nome' => 'Preta', 'hex' => '#111111']],
];

function payloadProduto(array $base, array $extra = []): array
{
    return array_merge([
        'title' => 'KIT MD BROS 150 2008',
        'description' => null,
        'status_id' => 1,
        'categoria_id' => $base['categoria']->id,
        'fotos' => [['id' => createFoto()->id]],
        'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '30,00']],
    ], $extra);
}

function produtoComVariantes(): array
{
    $catalogo = makeCatalogProduct();
    $catalogo['produto']->update([
        'codigo' => '1000',
        'variantes' => Variacoes::limparVariantes(VARIANTES_KIT),
        'variacoes' => Variacoes::gruposLegados(Variacoes::limparVariantes(VARIANTES_KIT)),
    ]);

    return $catalogo;
}

it('salva código e variantes, deriva o grupo "Opção" para o app antigo e expõe tudo no catálogo', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();

    $this->postJson('/api/produtos', payloadProduto($base, [
        'codigo' => ' 1000 ',
        'variantes' => [...VARIANTES_KIT, ['versao' => 'KS', 'cor' => ['nome' => 'vermelha']], ['versao' => null, 'cor' => null]],
        'variacoes' => [['nome' => 'Ignorado', 'valores' => ['x']]],
    ]))->assertOk();

    $produto = Produto::where('title', 'KIT MD BROS 150 2008')->firstOrFail();
    expect($produto->codigo)->toBe('1000')
        ->and($produto->variantes)->toBe([
            ['versao' => 'KS', 'cor' => ['nome' => 'Vermelha', 'hex' => '#d92828']],
            ['versao' => 'ES', 'cor' => ['nome' => 'Preta', 'hex' => '#111111']],
        ])
        ->and($produto->variacoes)->toBe([['nome' => 'Opção', 'valores' => ['KS / Vermelha', 'ES / Preta']]]);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.codigo')
        ->assertJsonPath('data.variantes.1.cor.nome', 'Preta')
        ->assertJsonPath('data.variacoes.0.valores', ['KS / Vermelha', 'ES / Preta']);
});

it('versão sem cor e cor sem versão são variantes válidas; sem variantes o legado de variações segue valendo', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();

    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => [['versao' => 'KSS'], ['cor' => ['nome' => 'Azul', 'hex' => '#2367d1']]]]))->assertOk();
    expect(Produto::firstWhere('title', 'KIT MD BROS 150 2008')->variacoes)->toBe([['nome' => 'Opção', 'valores' => ['KSS', 'Azul']]]);

    $this->postJson('/api/produtos', payloadProduto($base, ['title' => 'Legado', 'variacoes' => [['nome' => 'Cor', 'valores' => ['Azul']]]]))->assertOk();
    $legado = Produto::firstWhere('title', 'Legado');
    expect($legado->variantes)->toBeNull()->and($legado->codigo)->toBeNull()
        ->and($legado->variacoes)->toBe([['nome' => 'Cor', 'valores' => ['Azul']]]);
});

it('limita a 5 cores distintas e exige hex válido', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $cor = fn ($n) => ['versao' => 'V', 'cor' => ['nome' => "Cor $n", 'hex' => '#aabbcc']];

    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => array_map($cor, range(1, 6))]))
        ->assertUnprocessable()->assertJsonValidationErrors(['variantes']);

    // 5 cores com várias versões cada: ok (o teto é de cores, não de variantes).
    $variantes = [];
    foreach (range(1, 5) as $n) {
        $variantes[] = ['versao' => 'KS', 'cor' => $cor($n)['cor']];
        $variantes[] = ['versao' => 'ES', 'cor' => $cor($n)['cor']];
    }
    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => $variantes]))->assertOk();

    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => [['cor' => ['nome' => 'X', 'hex' => 'vermelho']]]]))
        ->assertUnprocessable()->assertJsonValidationErrors(['variantes.0.cor.hex']);
});

it('código não é único: dois produtos podem repetir, e o aviso lista quem já usa', function () {
    actingAsAdmin();
    $a = makeCatalogProduct(['title' => 'A'])['produto'];
    $b = makeCatalogProduct(['title' => 'B'])['produto'];
    $a->update(['codigo' => '1000']);

    $this->putJson("/api/produtos/{$b->id}", payloadProduto(makeCatalogProduct(), ['title' => 'B', 'codigo' => '1000']))->assertOk();
    expect($b->fresh()->codigo)->toBe('1000');

    $this->getJson('/api/produtos/codigos/1000')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson("/api/produtos/codigos/1000?exceto={$b->id}")->assertOk()
        ->assertJsonPath('data.0.title', 'A')->assertJsonCount(1, 'data');
    $this->getJson('/api/produtos/codigos/999')->assertOk()->assertJsonCount(0, 'data');
});

it('busca por código no picker e na tabela do admin, nunca no catálogo público', function () {
    actingAsAdmin();
    $achado = makeCatalogProduct(['title' => 'Faixa Titan'])['produto'];
    $achado->update(['codigo' => 'K1000']);
    makeCatalogProduct(['title' => 'Outro']);

    $titulos = fn ($r) => collect($r->json('data'))->pluck('title')->all();
    expect($titulos($this->getJson('/api/produtos?search=K10')))->toBe([])
        ->and($this->getJson('/api/produtos')->json('data.0'))->not->toHaveKey('codigo')
        ->and($titulos($this->getJson('/api/produtos/busca?q=K1000')))->toBe(['Faixa Titan']);

    $registros = $this->getJson('/api/produtos/table?search=K1000')->assertOk()->json('records');
    expect(collect($registros)->pluck('title')->all())->toBe(['Faixa Titan']);
});

it('o app antigo pede o grupo "Opção" e o pedido guarda o snapshot da variante e do código', function () {
    seedOrderStatuses();
    $catalogo = produtoComVariantes();
    $produto = $catalogo['produto'];

    $payload = cartPayload($produto, $catalogo['quantidades']->first(), ['quantidade' => 1]);
    $payload['variacoes'] = [
        ['opcoes' => ['KS / Vermelha'], 'quantidade' => 2],
        ['opcoes' => ['ES / Preta'], 'quantidade' => 3],
    ];

    $this->postJson('/api/pedidos', ['nome' => 'Cliente', 'telefone' => '11999990000', 'produtos' => [$payload]])->assertSuccessful();

    $linha = PedidoProduto::where('original_id', $produto->id)->firstOrFail();
    expect($linha->quantidade)->toBe(5)
        ->and($linha->codigo)->toBe('1000')
        ->and($linha->variacoes)->toBe([
            ['opcoes' => ['KS / Vermelha'], 'quantidade' => 2, 'variante' => ['versao' => 'KS', 'cor' => ['nome' => 'Vermelha', 'hex' => '#d92828']]],
            ['opcoes' => ['ES / Preta'], 'quantidade' => 3, 'variante' => ['versao' => 'ES', 'cor' => ['nome' => 'Preta', 'hex' => '#111111']]],
        ])
        ->and($linha->variacoes_resumo)->toBe('2× KS / Vermelha, 3× ES / Preta');

    // Snapshot: apagar as variantes e o código no produto não muda o pedido.
    $produto->update(['variantes' => null, 'variacoes' => null, 'codigo' => null]);
    expect($linha->fresh()->variacoes[0]['variante']['cor']['nome'])->toBe('Vermelha')->and($linha->fresh()->codigo)->toBe('1000');
});

it('combinação que saiu das variantes volta como item desatualizado (contrato antigo)', function () {
    seedOrderStatuses();
    $catalogo = produtoComVariantes();
    $payload = cartPayload($catalogo['produto'], $catalogo['quantidades']->first(), ['quantidade' => 3]);
    $payload['variacoes'] = [['opcoes' => ['KS / Vermelha'], 'quantidade' => 2], ['opcoes' => ['KS / Verde'], 'quantidade' => 1]];

    $this->postJson('/api/pedidos', ['nome' => 'Cliente', 'telefone' => '11999990000', 'produtos' => [$payload]])
        ->assertStatus(422)
        ->assertJsonPath('items.0.variacoes_alteradas', true)
        ->assertJsonPath('items.0.resolved_variacoes', [['opcoes' => ['KS / Vermelha'], 'quantidade' => 2]]);
});

it('PDF: layout da planilha, uma linha por variante com código, cor e versão do snapshot', function () {
    $pedido = Pedido::create(['status' => 'confirmado', 'nome' => 'Visitante', 'telefone' => '(99) 99999-0000']);
    $catalogo = makeCatalogProduct();
    $item = PedidoProduto::create([
        'title' => 'KIT MD BROS 150 2008', 'categoria_id' => $catalogo['categoria']->id, 'quantidade' => 5,
        'pedido_id' => $pedido->id, 'codigo' => '1000',
        'variacoes' => [
            ['opcoes' => ['KS / Vermelha'], 'quantidade' => 2, 'variante' => ['versao' => 'KS', 'cor' => ['nome' => 'Vermelha', 'hex' => '#d92828']]],
            ['opcoes' => ['ES / Preta'], 'quantidade' => 3, 'variante' => ['versao' => 'ES', 'cor' => ['nome' => 'Preta', 'hex' => '#111111']]],
        ],
    ]);
    $item->quantidades()->create(['prev_price' => null, 'price' => 30.0, 'quantidade_tipo_id' => $catalogo['tipo']->id, 'quantidade' => 1, 'produto_id' => $item->id]);

    $html = view('pdfs.pedido', ['pedido' => $pedido->fresh()])->render();

    expect(substr_count($html, 'KIT MD BROS 150 2008'))->toBe(2)
        ->and($html)->toContain('>1000<', 'Vermelha', 'Preta', 'R$ 60,00', 'R$ 90,00')
        ->and($html)->toMatch('/Cod\..*Produto.*Cor.*Var\..*Quant\..*V\.unit\..*Total/s');
});

it('PDF: pedido antigo sem snapshot mostra as opções na coluna VAR. e o id como código', function () {
    $pedido = Pedido::create(['status' => 'confirmado']);
    $catalogo = makeCatalogProduct();
    PedidoProduto::create([
        'original_id' => 77, 'title' => 'Antigo', 'categoria_id' => $catalogo['categoria']->id, 'quantidade' => 2,
        'pedido_id' => $pedido->id, 'variacoes' => [['opcoes' => ['KS', 'Azul'], 'quantidade' => 2]],
    ]);

    $html = view('pdfs.pedido', ['pedido' => $pedido->fresh()])->render();

    expect($html)->toContain('KS / Azul', '>77<');
});

it('tabela do admin: a busca (título OU código) respeita o filtro por categoria', function () {
    actingAsAdmin();
    $a = makeCatalogProduct(['title' => 'Faixa A']);
    $b = makeCatalogProduct(['title' => 'Faixa B']);

    $resposta = $this->getJson("/api/produtos/table?search=Faixa&filterBy=categoria_id&filterValue={$a['categoria']->id}")->assertOk();

    expect(collect($resposta->json('records'))->pluck('title')->all())->toBe(['Faixa A'])
        ->and($resposta->json('total_items'))->toBe(1);
});

it('reenvio do form: variantes com rótulo de 53 caracteres não dão 422 por causa da cópia legada', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    // Duas variantes: com uma só não há cópia legada (nada a escolher).
    $longa = [['versao' => str_repeat('V', 30), 'cor' => ['nome' => str_repeat('C', 20), 'hex' => '#aabbcc']],
        ['versao' => str_repeat('W', 30), 'cor' => ['nome' => str_repeat('C', 20), 'hex' => '#aabbcc']]];

    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => $longa]))->assertOk();
    $produto = Produto::firstWhere('title', 'KIT MD BROS 150 2008');

    // o form antigo reenvia `variacoes` recarregado (grupo "Opção" de 53 caracteres)
    $this->putJson("/api/produtos/{$produto->id}", payloadProduto($base, ['variantes' => $longa, 'variacoes' => $produto->variacoes]))->assertOk();

    expect($produto->fresh()->variacoes[0]['valores'][0])->toHaveLength(53);
});

it('remover todas as variantes remove a grade, mesmo com o form reenviando a cópia derivada', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => VARIANTES_KIT]))->assertOk();
    $produto = Produto::firstWhere('title', 'KIT MD BROS 150 2008');
    expect($produto->variacoes)->not->toBeNull();

    $this->putJson("/api/produtos/{$produto->id}", payloadProduto($base, ['variantes' => [], 'variacoes' => $produto->variacoes]))->assertOk();

    $produto = $produto->fresh();
    expect($produto->variantes)->toBeNull()->and($produto->variacoes)->toBeNull();

    // grade antiga editada de verdade segue valendo
    $this->putJson("/api/produtos/{$produto->id}", payloadProduto($base, ['variacoes' => [['nome' => 'Cor', 'valores' => ['Azul']]]]))->assertOk();
    expect($produto->fresh()->variacoes)->toBe([['nome' => 'Cor', 'valores' => ['Azul']]]);
});

it('remover as variantes remove a grade mesmo se o form reenviar a cópia derivada em outra ordem', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $this->postJson('/api/produtos', payloadProduto($base, ['variantes' => VARIANTES_KIT]))->assertOk();
    $produto = Produto::firstWhere('title', 'KIT MD BROS 150 2008');
    $invertida = [['nome' => 'Opção', 'valores' => array_reverse($produto->variacoes[0]['valores'])]];

    $this->putJson("/api/produtos/{$produto->id}", payloadProduto($base, ['variantes' => [], 'variacoes' => $invertida]))->assertOk();

    expect($produto->fresh()->variacoes)->toBeNull();
});

it('total_items e page_count da tabela do admin respeitam a busca', function () {
    actingAsAdmin();
    foreach (['Capa Biz', 'Capa Titan', 'Kit Tank', 'Guidão Fan'] as $titulo) {
        createCatalogProduto($titulo);
    }

    $this->getJson('/api/produtos/table?offset=0&limit=1&search=Capa&orderColumn=title&orderDir=asc')
        ->assertOk()
        ->assertJsonPath('total_items', 2)
        ->assertJsonPath('page_count', 2)
        ->assertJsonCount(1, 'records');
});
