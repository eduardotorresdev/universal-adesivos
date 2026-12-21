<?php

use App\Models\Categoria;
use App\Models\Produto;
use Illuminate\Support\Facades\DB;

// ADR 0022, fase 4 (site): filtros da árvore (marca, modelo, cilindrada...), variante com cor e `codigo` interno.

function noArvore(string $grupo, string $slug, string $title, ?Categoria $pai = null): Categoria
{
    $no = new Categoria;
    $no->forceFill(['grupo' => $grupo, 'slug' => $slug, 'title' => $title, 'status_id' => 1, 'parent_id' => $pai?->id])->save();

    return $no;
}

function produtoNo(string $title, Categoria $tipo, array $nos = [], array $extra = []): Produto
{
    $p = Produto::create(['title' => $title, 'status_id' => 1, 'categoria_id' => $tipo->id] + $extra);
    foreach ($nos as $n) {
        DB::table('categoria_produto')->insert(['categoria_id' => $n->id, 'produto_id' => $p->id, 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }

    return $p;
}

function arvoreMigrada(): array
{
    seedCatalogStatus();
    $tipo = createTipo('protetores', 'Protetores');
    $honda = noArvore('moto', 'honda', 'Honda');
    $biz = noArvore('moto', 'biz', 'Biz', $honda);
    $pop = noArvore('moto', 'pop', 'Pop', $honda);
    $yamaha = noArvore('moto', 'yamaha', 'Yamaha');
    $c125 = noArvore('cilindrada', '125', '125');
    $c160 = noArvore('cilindrada', '160', '160');
    $p = [
        'biz125' => produtoNo('Protetor Biz 125', $tipo, [$honda, $biz, $c125]),
        'biz160' => produtoNo('Protetor Biz 160', $tipo, [$honda, $biz, $c160]),
        'pop' => produtoNo('Protetor Pop', $tipo, [$honda, $pop]),
        'yamaha' => produtoNo('Protetor Yamaha', $tipo, [$yamaha]),
    ];

    return compact('tipo', 'p');
}

beforeEach(fn () => $this->withoutVite());

it('links antigos de marca, modelo e filtro plano redirecionam (301) para os filtros do drawer', function () {
    arvoreMigrada();

    $this->get('/categorias/protetores?marca=honda&modelo=biz&cilindrada[]=160&ordenar-por=codigo')
        ->assertStatus(301)
        ->assertRedirect(route('categoria', 'protetores').'?'.http_build_query(['ordenar-por' => 'codigo', 'filtros' => ['marca_moto' => ['honda'], 'modelo_moto' => ['biz'], 'cilindrada' => ['160']]]));

    $this->followingRedirects()->get('/categorias/protetores?marca=honda&modelo=biz&cilindrada[]=160')->assertOk()
        ->assertSee('Protetor Biz 160')->assertDontSee('Protetor Biz 125')->assertDontSee('Protetor Pop');
});

it('filtros na URL (GET) filtram a home, a busca e a categoria pelo mesmo contrato do app', function () {
    arvoreMigrada();

    $this->get('/?filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz&filtros[cilindrada][]=160')->assertOk()
        ->assertSee('Protetor Biz 160')->assertDontSee('Protetor Biz 125')->assertDontSee('Protetor Yamaha')
        // Marca, modelo e ano são da barra: o badge conta só o que está no drawer (aqui, a cilindrada).
        ->assertSee('aria-label="Filtros, 1 ativo"', false)->assertSee('<span class="filtros__badge" aria-hidden="true">1</span>', false);

    $this->get('/?busca=Protetor&filtros[marca_moto][]=yamaha')->assertOk()
        ->assertSee('Protetor Yamaha')->assertDontSee('Protetor Pop')
        ->assertSee('<input type="hidden" name="busca" value="Protetor">', false);

    $this->get('/categorias/protetores?filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->assertOk()
        ->assertSee('Protetor Biz 125')->assertDontSee('Protetor Pop')
        ->assertSee('"categoria_slug":"protetores"', false);

    // OU dentro da faceta, E entre facetas.
    $this->get('/?filtros[marca_moto][]=honda&filtros[marca_moto][]=yamaha')->assertOk()
        ->assertSee('Protetor Pop')->assertSee('Protetor Yamaha');
});

it('opção que não existe é ignorada e a faceta sem o pai escolhido sai, como a cascata do drawer', function () {
    arvoreMigrada();

    $this->get('/?filtros[marca_moto][]=honda&filtros[marca_moto][]=nao-existe')->assertOk()
        ->assertSee('Protetor Pop')->assertDontSee('Protetor Yamaha')
        ->assertSee('class="barra__aba barra__aba--ativa" aria-current="true">Honda', false);

    // Modelo sem marca: o drawer não mostra a seção, então o filtro não vale.
    $this->get('/?filtros[modelo_moto][]=biz')->assertOk()
        ->assertSee('Protetor Pop')->assertSee('Protetor Yamaha')->assertDontSee('filtros__badge', false);
});

it('a contagem do drawer (GET /api/categorias/contagens) bate com a listagem do site no mesmo contexto', function () {
    arvoreMigrada();
    $casos = [
        ['/', [], ['filtros' => ['marca_moto' => ['honda']]]],
        ['/', ['search' => 'Biz'], ['busca' => 'Biz', 'filtros' => ['marca_moto' => ['honda'], 'modelo_moto' => ['biz'], 'cilindrada' => ['125']]]],
        ['/categorias/protetores', ['categoria_slug' => 'protetores'], ['filtros' => ['marca_moto' => ['honda'], 'modelo_moto' => ['biz']]]],
        ['/categorias/protetores', ['categoria_slug' => 'protetores'], []],
    ];

    foreach ($casos as [$pagina, $contexto, $query]) {
        $listagem = $this->get($pagina.'?'.http_build_query($query))->assertOk()->viewData('produtos')->total();
        $contagem = $this->getJson('/api/categorias/contagens?'.http_build_query($contexto + ['filtros' => $query['filtros'] ?? []]))
            ->assertOk()->json('data.total');
        expect($contagem)->toBe($listagem)->and($listagem)->toBeGreaterThan(0);
    }
});

it('produto com "Também em" aparece na página do outro tipo, na contagem e na faceta Tipo de produto', function () {
    ['tipo' => $protetores] = arvoreMigrada();
    $kits = createTipo('kits', 'Kits');
    $p = produtoNo('Kit Protetor Duplo', $protetores);
    app(\App\Services\CategoriaArvoreService::class)->vincular($p, [$kits->id]);

    $this->get('/categorias/kits')->assertOk()->assertSee('Kit Protetor Duplo');
    expect($this->getJson('/api/categorias/contagens?categoria_slug=kits')->json('data.total'))->toBe(1);
    $this->get('/?filtros[tipo_produto][]=kits')->assertOk()->assertSee('Kit Protetor Duplo')->assertDontSee('Protetor Pop');
    expect($this->getJson('/api/categorias/contagens?filtros[tipo_produto][]=kits')->json('data.total'))->toBe(1);
});

it('com filtro aplicado, mostra o total e um chip por opção; o ✕ tira só ela (com a cascata) e volta à página 1', function () {
    arvoreMigrada();

    $r = $this->get('/?ordenar-por=codigo&pagina=2&filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz&filtros[cilindrada][]=125&filtros[cilindrada][]=160')->assertOk()
        ->assertSee('<p class="filtros-ativos__total" role="status">2 produtos</p>', false)
        ->assertSee('aria-label="Remover filtro 125"', false)->assertSee('aria-label="Remover filtro 160"', false)
        ->assertDontSee('aria-label="Remover filtro Honda"', false);
    $moto = route('home').'?ordenar-por=codigo&filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmodelo_moto%5D%5B%5D=biz';
    // Marca e modelo ficam na barra (também na home), não em chip. Cada ✕ tira só a sua cilindrada; Limpar filtros
    // mantém a barra e a ordenação.
    expect($r->viewData('ativos'))->toBe([
        'chips' => [
            ['label' => '125', 'url' => $moto.'&filtros%5Bcilindrada%5D%5B%5D=160'],
            ['label' => '160', 'url' => $moto.'&filtros%5Bcilindrada%5D%5B%5D=125'],
        ],
        'limpar' => $moto,
    ]);

    $this->get('/')->assertOk()->assertDontSee('filtros-ativos__chip', false);
});

it('busca por código (só número) não mostra o botão de filtros', function () {
    $r = arvoreMigrada();

    $this->get('/')->assertOk()->assertSee('filtros__abrir', false);
    $this->get('/?busca='.$r['p']['pop']->id)->assertOk()->assertSee('Protetor Pop')->assertDontSee('filtros__abrir', false);
});

it('o tipo mostra o produto que ainda mora numa subcategoria antiga', function () {
    $r = arvoreMigrada();
    $sub = createTipo('protetor-biz', 'Protetor Biz', $r['tipo']);
    $honda = Categoria::withoutGlobalScope('grupo')->where('slug', 'honda')->first();
    produtoNo('Protetor na subcategoria', $sub, [$honda]);

    $this->get('/categorias/protetores?filtros[marca_moto][]=honda')->assertOk()->assertSee('Protetor na subcategoria');
});

it('a regra de segmento continua valendo na navegação pela árvore', function () {
    $r = arvoreMigrada();
    createSegmento()->produtos()->attach($r['p']['pop']->id);

    $this->get('/categorias/protetores?filtros[marca_moto][]=honda')->assertOk()->assertDontSee('Protetor Pop');

    $segmento = createSegmento(['nome' => 'Clube']);
    $segmento->produtos()->attach($r['p']['pop']->id);
    $cliente = createCliente();
    $segmento->clientes()->attach($cliente->id);
    $this->actingAs($cliente)->get('/categorias/protetores?filtros[marca_moto][]=honda')->assertOk()->assertSee('Protetor Pop');
});

it('o código interno não aparece no HTML do site nem entra na busca', function () {
    seedCatalogStatus();
    $tipo = createTipo('protetores', 'Protetores');
    produtoNo('Protetor Secreto', $tipo, [], ['codigo' => 'K-9X7Z']);

    $this->get('/')->assertOk()->assertSee('Protetor Secreto')->assertDontSee('K-9X7Z');
    $this->get('/categorias/protetores')->assertOk()->assertDontSee('K-9X7Z');
    $this->get('/?busca=K-9X7Z')->assertOk()->assertDontSee('Protetor Secreto');

    $cliente = createCliente();
    $this->actingAs($cliente)->get('/lancamentos')->assertOk()->assertDontSee('K-9X7Z');
});

it('mostra a amostra de cor das variantes no card e o produto leva as variantes para o carrinho', function () {
    seedCatalogStatus();
    $tipo = createTipo('protetores', 'Protetores');
    produtoNo('Faixa Titan', $tipo, [], ['codigo' => 'K1', 'variantes' => [
        ['versao' => 'KSS', 'cor' => ['nome' => 'Vermelho', 'hex' => '#d92828']],
        ['versao' => 'S', 'cor' => ['nome' => 'Azul', 'hex' => '#0000ff']],
    ], 'variacoes' => [['nome' => 'Opção', 'valores' => ['KSS / Vermelho', 'S / Azul']]]]);

    $this->get('/')->assertOk()
        ->assertSee('background: #d92828', false)->assertSee('title="Azul"', false)
        ->assertSee('KSS \/ Vermelho', false);
});

it('a Área do Cliente mostra versão e cor do pedido, sem o código', function () {
    seedCatalogStatus();
    $cliente = createCliente();
    $pedido = \App\Models\Pedido::create(['usuario_id' => $cliente->id, 'status' => 'entregue']);
    \App\Models\PedidoProduto::create([
        'pedido_id' => $pedido->id, 'categoria_id' => createTipo('x', 'X')->id, 'title' => 'Faixa Titan', 'quantidade' => 2, 'codigo' => 'K-PED-1',
        'variacoes' => [['opcoes' => ['KSS / Vermelho'], 'quantidade' => 2, 'variante' => ['versao' => 'KSS', 'cor' => ['nome' => 'Vermelho', 'hex' => '#d92828']]]],
    ]);

    $this->actingAs($cliente)->get('/area-do-cliente')->assertOk()
        ->assertSee('2× KSS / Vermelho')->assertSee('background: #d92828', false)->assertDontSee('K-PED-1');
});

it('parâmetros de query em array não derrubam o site (500)', function () {
    ['tipo' => $tipo] = arvoreMigrada();

    foreach (['marca[]=x', 'modelo[]=x', 'busca[]=x', 'ordenar-por[]=x', 'cilindrada[][]=x', 'filtros=x', 'filtros[marca_moto][][]=x', 'filtros[nao_existe][]=x'] as $q) {
        $this->followingRedirects()->get("/categorias/protetores?$q")->assertOk();
    }
    $this->get('/?busca[]=x&ordenar-por[]=x')->assertOk();
});

it('categoria inexistente no site é 404; subcategoria antiga desativada segue abrindo', function () {
    $f = arvoreMigrada();
    $antiga = createTipo('protetor-biz-antigo', 'Protetor Biz antigo', $f['tipo'], ['status_id' => 2]);

    $this->get('/categorias/nao-existe')->assertNotFound();
    $this->get("/categorias/{$antiga->slug}")->assertOk();
    $this->get('/categorias/protetores')->assertOk()->assertSee('Protetor Biz 125');
});

it('thumb do tipo na home cai para a foto da subcategoria e, sem ela, para a de um produto', function () {
    \Illuminate\Support\Facades\Storage::fake();
    foreach (['produtos/pop.jpg', 'categorias/tanque.jpg', 'categorias/protetores.jpg'] as $f) {
        \Illuminate\Support\Facades\Storage::put($f, 'x'); // Foto::url só existe se o arquivo existe
    }
    ['tipo' => $tipo, 'p' => $p] = arvoreMigrada();
    $p['pop']->Fotos()->create(['path' => 'produtos/pop.jpg']);

    $this->get('/')->assertOk()->assertSee('produtos/pop.jpg');

    noArvore('tipo', 'protetor-tanque', 'Protetor de tanque', $tipo)->Foto()->create(['path' => 'categorias/tanque.jpg']);
    $this->get('/')->assertOk()->assertSee('categorias/tanque.jpg');

    $tipo->Foto()->create(['path' => 'categorias/protetores.jpg']);
    $this->get('/')->assertOk()->assertSee('categorias/protetores.jpg');
});

/** Fixture da barra: a árvore base + anos ("Até 2017" e "2018 a 2021" com produto; "2030" sem). */
function arvoreComAnos(): array
{
    $f = arvoreMigrada();
    $no = fn ($slug) => Categoria::withoutGlobalScope('grupo')->where('slug', $slug)->first();
    $ate2017 = noArvore('ano', 'ate-2017', 'Até 2017');
    $ate2017->forceFill(['metadata' => ['ano_fim' => 2017]])->save();
    noArvore('ano', '2030', '2030')->forceFill(['metadata' => ['ano_inicio' => 2030]])->save();
    produtoNo('Protetor Biz antigo', $f['tipo'], [$no('honda'), $no('biz'), $ate2017]);
    $de2018 = noArvore('ano', '2018-a-2021', '2018 a 2021');
    $de2018->forceFill(['metadata' => ['ano_inicio' => 2018, 'ano_fim' => 2021]])->save();
    produtoNo('Protetor Biz novo', $f['tipo'], [$no('honda'), $no('biz'), $de2018]);

    return $f;
}

$abas = fn (array $linha) => array_map(fn ($o) => [$o['label'], $o['total'], $o['ativo']], $linha['opcoes']);

it('barra Marca › Modelo › Ano no tipo: abas com contagem, o nível seguinte só com um item escolhido, links e caminho', function () use ($abas) {
    arvoreComAnos();
    $url = route('categoria', 'protetores');

    $barra = $this->get('/categorias/protetores')->assertOk()->viewData('barra');
    expect(array_column($barra['linhas'], 'faceta'))->toBe(['marca_moto'])
        ->and($abas($barra['linhas'][0]))->toBe([['Todas', 6, true], ['Honda', 5, false], ['Yamaha', 1, false]])
        ->and($barra['linhas'][0]['opcoes'][1]['url'])->toBe($url.'?filtros%5Bmarca_moto%5D%5B%5D=honda');

    $r = $this->get('/categorias/protetores?ordenar-por=codigo&pagina=2&filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->assertOk();
    $barra = $r->viewData('barra');
    expect(array_column($barra['linhas'], 'faceta'))->toBe(['marca_moto', 'modelo_moto', 'ano'])
        ->and($abas($barra['linhas'][0]))->toBe([['Todas', 6, false], ['Honda', 5, true], ['Yamaha', 1, false]])
        ->and($abas($barra['linhas'][1]))->toBe([['Todos', 5, false], ['Biz', 4, true], ['Pop', 1, false]])
        // Ano: os intervalos da árvore, só os que têm produto ("2030" não tem).
        ->and($abas($barra['linhas'][2]))->toBe([['Todos', 4, true], ['2018 a 2021', 1, false], ['Até 2017', 1, false]])
        // Trocar o modelo mantém a marca e a ordenação e volta à página 1; "Todas" tira marca e modelo.
        ->and($barra['linhas'][1]['opcoes'][2]['url'])->toBe($url.'?ordenar-por=codigo&filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmodelo_moto%5D%5B%5D=pop')
        ->and($barra['linhas'][0]['opcoes'][0]['url'])->toBe($url.'?ordenar-por=codigo')
        ->and(array_column($barra['caminho'], 'label'))->toBe(['Protetores', 'Honda', 'Biz']);
    $r->assertSee('class="barra__aba barra__aba--ativa" aria-current="true">Biz <span class="barra__n">4</span>', false)
        ->assertSee('<span aria-current="page">Biz</span>', false)
        ->assertSee('<p class="filtros-ativos__total" role="status">4 produtos</p>', false);

    // Cada aba leva a uma lista com exatamente o número que ela mostra.
    foreach ($barra['linhas'] as $linha) {
        foreach ($linha['opcoes'] as $o) {
            expect($this->get($o['url'])->viewData('produtos')->total())->toBe($o['total']);
        }
    }

});

it('a barra também fica em "Todos tipos" e na busca, com as contagens do contexto; não na busca por código', function () use ($abas) {
    $r = arvoreComAnos();

    $home = $this->get('/?filtros[marca_moto][]=honda')->assertOk()->viewData('barra');
    expect($abas($home['linhas'][0]))->toBe([['Todas', 6, false], ['Honda', 5, true], ['Yamaha', 1, false]])
        ->and(array_column($home['caminho'], 'label'))->toBe(['Todos os tipos', 'Honda'])
        ->and($home['linhas'][0]['opcoes'][0]['url'])->toBe(route('home'))
        // Fora de um tipo o drawer tem o tipo: o botão Filtros fica.
        ->and($home['filtros_extras'])->toBeTrue();

    $busca = $this->get('/?busca=Protetor')->assertOk()->viewData('barra');
    expect($abas($busca['linhas'][0]))->toBe([['Todas', 6, true], ['Honda', 5, false], ['Yamaha', 1, false]])
        ->and($busca['caminho'][0]['label'])->toBe('Busca "Protetor"')
        ->and($busca['linhas'][0]['opcoes'][1]['url'])->toBe(route('home').'?busca=Protetor&filtros%5Bmarca_moto%5D%5B%5D=honda');

    // Um nível com uma opção só além de "Todas" não é escolha: a linha some ("Biz" só tem Honda, e só o modelo Biz).
    $biz = $this->get('/?busca=Biz')->assertOk()->viewData('barra');
    expect($biz['linhas'])->toBe([])->and(array_column($biz['caminho'], 'label'))->toBe(['Busca "Biz"']);
    // Escolhida, a opção única segue no caminho e o nível de baixo aparece.
    $honda = $this->get('/?busca=Biz&filtros[marca_moto][]=honda')->viewData('barra');
    expect(array_column($honda['linhas'], 'faceta'))->toBe([])
        ->and(array_column($honda['caminho'], 'label'))->toBe(['Busca "Biz"', 'Honda']);
    $this->get('/?busca='.$r['p']['pop']->id)->assertOk()->assertDontSee('class="barra"', false);

    // Cada aba leva a uma lista com exatamente o número que ela mostra (home e busca).
    foreach ([...$home['linhas'], ...$busca['linhas']] as $linha) {
        foreach ($linha['opcoes'] as $o) {
            expect($this->get($o['url'])->viewData('produtos')->total())->toBe($o['total']);
        }
    }

    // O app: sem tipo, a mesma barra e o botão Filtros.
    $api = $this->getJson('/api/categorias/barras?filtros[marca_moto][]=honda')->assertOk()->json('data');
    expect(array_map(fn ($o) => [$o['label'], $o['total'], $o['ativo']], $api['linhas'][0]['opcoes']))->toBe($abas($home['linhas'][0]))
        ->and($api['filtros_extras'])->toBeTrue();

    // Mesma ordem em todo contexto: a da árvore (`ordem`, depois título), não a das contagens.
    Categoria::withoutGlobalScope('grupo')->where('slug', 'yamaha')->update(['ordem' => -1]);
    app(\App\Services\CategoriaArvoreService::class)->esquecer();
    $marcas = fn (string $url) => array_column($this->get($url)->viewData('barra')['linhas'][0]['opcoes'], 'label');
    expect($marcas('/'))->toBe(['Todas', 'Yamaha', 'Honda'])
        ->and($marcas('/categorias/protetores'))->toBe(['Todas', 'Yamaha', 'Honda'])
        ->and($marcas('/?busca=Protetor'))->toBe(['Todas', 'Yamaha', 'Honda']);
});

it('botão Filtros só com cilindrada, cor, acabamento ou tema; marca, modelo e ano não viram chip nem contam no badge', function () {
    arvoreComAnos();
    $url = route('categoria', 'protetores');

    // Sem modelo, a cilindrada não se aplica, e não há cor, acabamento nem tema: sem botão.
    $this->get('/categorias/protetores?filtros[marca_moto][]=honda')->assertOk()->assertDontSee('filtros__abrir', false);

    $r = $this->get('/categorias/protetores?filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz&filtros[cilindrada][]=125')->assertOk()
        ->assertSee('aria-label="Filtros, 1 ativo"', false)
        // A seleção da barra vai no submit do drawer como campo oculto.
        ->assertSee('<input type="hidden" name="filtros[modelo_moto][]" value="biz">', false);
    expect($r->viewData('ativos'))->toBe([
        'chips' => [['label' => '125', 'url' => $url.'?filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmodelo_moto%5D%5B%5D=biz']],
        'limpar' => $url.'?filtros%5Bmarca_moto%5D%5B%5D=honda&filtros%5Bmodelo_moto%5D%5B%5D=biz',
    ]);
    // Com a cilindrada, o ano "Até 2017" fica sem produto: a linha de ano não aparece.
    expect(array_column($r->viewData('barra')['linhas'], 'faceta'))->toBe(['marca_moto', 'modelo_moto']);
});

it('GET /api/categorias/barras (app) devolve a mesma barra do site, e 422 para filtro inválido', function () {
    arvoreComAnos();
    $site = $this->get('/categorias/protetores?filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->viewData('barra');

    $api = $this->getJson('/api/categorias/barras?categoria_slug=protetores&filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->assertOk()->json('data');
    expect($api['linhas'])->toBe(array_map(fn ($l) => array_merge($l, ['opcoes' => array_map(fn ($o) => \Illuminate\Support\Arr::except($o, 'url'), $l['opcoes'])]), $site['linhas']))
        ->and(array_column($api['caminho'], 'slug'))->toBe(['honda', 'biz'])
        ->and($api['filtros_extras'])->toBeTrue();

    $this->getJson('/api/categorias/barras?filtros[nao_existe][]=x')->assertStatus(422);
});

it('Adicionar fica na lista (card com o lugar do "✓ No carrinho") e o carrinho tem "Continuar comprando" na linha do título', function () {
    ['p' => $p] = arvoreMigrada();

    $this->get('/categorias/protetores')->assertOk()
        ->assertSee('data-produto-id="'.$p['pop']->id.'"', false)
        ->assertSee('<span class="produto__action-no-carrinho"></span>', false);
    // Sem lista visitada a volta é a home; continuarComprando.ts troca pelo endereço da última lista.
    $this->get('/minha-compra')->assertOk()
        ->assertSee('<a href="'.url('/').'" class="header__continuar">', false);
});

it('a listagem não faz uma query por card (foto, embalagem, tipo) nem por tipo no carrossel', function () {
    $f = arvoreMigrada();
    $un = \App\Models\QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n} un', 'slug' => 'un-'.uniqid()]);
    $novos = function (int $n) use ($f, $un) {
        foreach (range(1, $n) as $i) {
            $p = produtoNo('Protetor extra '.uniqid(), $f['tipo']);
            $p->Quantidades()->create(['price' => 10, 'quantidade' => 1, 'quantidade_tipo_id' => $un->id]);
            $p->Quantidades()->create(['price' => 9, 'quantidade' => 5, 'quantidade_tipo_id' => $un->id]);
            $p->Fotos()->create(['path' => 'produtos/x.jpg', 'thumb_path' => 'produtos/thumbs/x.jpg', 'hash' => 'LEHV6nWB2yk8pyo0adR*.7kCMdnj']);
        }
    };
    $queries = function (string $url) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();

        return count(DB::getQueryLog());
    };

    $novos(2);
    $antes = [$queries('/'), $queries('/categorias/protetores')];
    $novos(6);
    expect([$queries('/'), $queries('/categorias/protetores')])->toBe($antes);
});

it('o placeholder do blurhash é decodificado uma vez e sai do cache nas visitas seguintes', function () {
    $f = arvoreMigrada();
    $hash = 'LEHV6nWB2yk8pyo0adR*.7kCMdnj';
    $f['p']['pop']->Fotos()->create(['path' => 'produtos/x.jpg', 'thumb_path' => 'produtos/thumbs/x.jpg', 'hash' => $hash]);
    \Illuminate\Support\Facades\Cache::forget('blurhash:'.sha1($hash));

    $html = $this->get('/')->assertOk()->getContent();
    $img = \Illuminate\Support\Facades\Cache::get('blurhash:'.sha1($hash));
    expect($img)->toBeString()->not->toBeEmpty()
        ->and(base64_decode($img, true))->toStartWith("\xFF\xD8") // JPEG
        ->and($html)->toContain('data:image/png;base64,'.$img);
});

it('ano na barra: só faixas com produto ligado direto viram aba; o clique segue pelo "cruza"', function () use ($abas) {
    arvoreComAnos(); // Biz: "Até 2017" e "2018 a 2021", cada uma com 1 produto ligado direto
    $ano = function (string $slug, string $titulo, ?int $inicio, ?int $fim) {
        noArvore('ano', $slug, $titulo)->forceFill(['metadata' => array_filter(['ano_inicio' => $inicio, 'ano_fim' => $fim])])->save();
    };
    // Faixas que cruzam com as dos produtos, mas sem produto ligado: antes viravam abas repetidas.
    $ano('2009-a-2013', '2009 a 2013', 2009, 2013);
    $ano('2015-a-2019', '2015 a 2019', 2015, 2019);

    $url = '/categorias/protetores?filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz';
    $linha = collect($this->get($url)->assertOk()->viewData('barra')['linhas'])->firstWhere('faceta', 'ano');
    expect($abas($linha))->toBe([['Todos', 4, true], ['2018 a 2021', 1, false], ['Até 2017', 1, false]]);

    // Por URL (ou pelo drawer), a faixa sem produto direto continua filtrando pelo "cruza", e a barra a mostra ativa.
    $r = $this->get($url.'&filtros[ano][]=2015-a-2019')->assertOk();
    expect($r->viewData('produtos')->pluck('title')->sort()->values()->all())->toBe(['Protetor Biz antigo', 'Protetor Biz novo'])
        ->and($abas(collect($r->viewData('barra')['linhas'])->firstWhere('faceta', 'ano')))
        ->toBe([['Todos', 4, false], ['2015 a 2019', 2, true], ['2018 a 2021', 1, false], ['Até 2017', 1, false]]);
});
