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
        ->assertSee('aria-label="Filtros, 3 ativos"', false)->assertSee('<span class="filtros__badge" aria-hidden="true">3</span>', false);

    $this->get('/?busca=Protetor&filtros[marca_moto][]=yamaha')->assertOk()
        ->assertSee('Protetor Yamaha')->assertDontSee('Protetor Pop')
        ->assertSee('<input type="hidden" name="busca" value="Protetor">', false);

    $this->get('/categorias/protetores?filtros[marca_moto][]=honda&filtros[modelo_moto][]=pop')->assertOk()
        ->assertSee('Protetor Pop')->assertDontSee('Protetor Biz 125')
        ->assertSee('"categoria_slug":"protetores"', false);

    // OU dentro da faceta, E entre facetas.
    $this->get('/?filtros[marca_moto][]=honda&filtros[marca_moto][]=yamaha')->assertOk()
        ->assertSee('Protetor Pop')->assertSee('Protetor Yamaha');
});

it('opção que não existe é ignorada e a faceta sem o pai escolhido sai, como a cascata do drawer', function () {
    arvoreMigrada();

    $this->get('/?filtros[marca_moto][]=honda&filtros[marca_moto][]=nao-existe')->assertOk()
        ->assertSee('Protetor Pop')->assertDontSee('Protetor Yamaha')->assertSee('aria-label="Filtros, 1 ativo"', false);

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

    $r = $this->get('/?ordenar-por=codigo&pagina=2&filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->assertOk()
        ->assertSee('<p class="filtros-ativos__total" role="status">2 produtos</p>', false)
        ->assertSee('aria-label="Remover filtro Honda"', false)->assertSee('aria-label="Remover filtro Biz"', false);
    $base = route('home').'?ordenar-por=codigo';
    // Tirar Honda tira Biz (modelo depende da marca); tirar Biz deixa Honda; Limpar tudo deixa só a ordenação.
    expect($r->viewData('ativos'))->toBe([
        'chips' => [
            ['label' => 'Honda', 'url' => $base],
            ['label' => 'Biz', 'url' => $base.'&'.http_build_query(['filtros' => ['marca_moto' => ['honda']]])],
        ],
        'limpar' => $base,
    ]);

    $this->get('/')->assertOk()->assertDontSee('filtros-ativos', false);
});

it('na página do tipo, os links de marca e modelo usam o formato do drawer (filtros[...]) e marcam o ativo', function () {
    arvoreMigrada();
    $base = route('categoria', 'protetores');

    $this->get('/categorias/protetores')->assertOk()
        ->assertSee('href="'.e($base.'?'.http_build_query(['filtros' => ['marca_moto' => ['honda']]])).'"', false)
        ->assertDontSee('arvore__lista--modelos', false);

    $r = $this->get('/categorias/protetores?ordenar-por=codigo&filtros[marca_moto][]=honda&filtros[modelo_moto][]=biz')->assertOk()
        ->assertSee('arvore__lista--modelos', false)->assertDontSee('Protetor Pop');
    $nav = $r->viewData('navegacao');
    expect(collect($nav['marcas'])->firstWhere('title', 'Honda')['ativo'])->toBeTrue()
        ->and(collect($nav['modelos'])->firstWhere('title', 'Biz')['ativo'])->toBeTrue()
        ->and(collect($nav['modelos'])->firstWhere('title', 'Pop')['url'])
        ->toBe($base.'?'.http_build_query(['ordenar-por' => 'codigo', 'filtros' => ['modelo_moto' => ['pop'], 'marca_moto' => ['honda']]]))
        ->and($nav['todas'])->toBe($base.'?ordenar-por=codigo');

    $this->get('/')->assertOk()->assertDontSee('arvore__lista', false);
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
