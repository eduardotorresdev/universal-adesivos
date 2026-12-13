<?php

use App\Models\Categoria;
use App\Models\Produto;
use Illuminate\Support\Facades\DB;

// ADR 0022, fase 4 (site): navegação Tipo > Marca > Modelo, filtros planos, variante com cor e `codigo` interno.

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

it('navega Tipo > Marca > Modelo pela árvore e cada recorte lista só o que cabe', function () {
    arvoreMigrada();

    $this->get('/categorias/protetores')->assertOk()
        ->assertSee('arvore__lista--marcas', false)
        ->assertSee('Protetor Biz 125')->assertSee('Protetor Pop')->assertSee('Protetor Yamaha');

    $this->get('/categorias/protetores?marca=honda')->assertOk()
        ->assertSee('arvore__lista--modelos', false)
        ->assertSee('Protetor Biz 125')->assertSee('Protetor Pop')->assertDontSee('Protetor Yamaha');

    $this->get('/categorias/protetores?marca=honda&modelo=biz')->assertOk()
        ->assertSee('Protetor Biz 125')->assertSee('Protetor Biz 160')
        ->assertDontSee('Protetor Pop')->assertDontSee('Protetor Yamaha');
});

it('cilindrada é filtro plano, combinado com o modelo', function () {
    arvoreMigrada();

    $this->get('/categorias/protetores?marca=honda&modelo=biz&cilindrada[]=160')->assertOk()
        ->assertSee('Protetor Biz 160')->assertDontSee('Protetor Biz 125');
});

it('o tipo mostra o produto que ainda mora numa subcategoria antiga', function () {
    $r = arvoreMigrada();
    $sub = createTipo('protetor-biz', 'Protetor Biz', $r['tipo']);
    $honda = Categoria::withoutGlobalScope('grupo')->where('slug', 'honda')->first();
    produtoNo('Protetor na subcategoria', $sub, [$honda]);

    $this->get('/categorias/protetores?marca=honda')->assertOk()->assertSee('Protetor na subcategoria');
});

it('a regra de segmento continua valendo na navegação pela árvore', function () {
    $r = arvoreMigrada();
    createSegmento()->produtos()->attach($r['p']['pop']->id);

    $this->get('/categorias/protetores?marca=honda')->assertOk()->assertDontSee('Protetor Pop');

    $segmento = createSegmento(['nome' => 'Clube']);
    $segmento->produtos()->attach($r['p']['pop']->id);
    $cliente = createCliente();
    $segmento->clientes()->attach($cliente->id);
    $this->actingAs($cliente)->get('/categorias/protetores?marca=honda')->assertOk()->assertSee('Protetor Pop');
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

    foreach (['marca[]=x', 'modelo[]=x', 'busca[]=x', 'ordenar-por[]=x', 'cilindrada[][]=x'] as $q) {
        $this->get("/categorias/protetores?$q")->assertOk();
    }
    $this->get('/?busca[]=x&ordenar-por[]=x')->assertOk();
});

it('o link "Todas as marcas" não termina em "?" vazio', function () {
    arvoreMigrada();

    $this->get('/categorias/protetores')->assertOk()
        ->assertSee('href="'.route('categoria', 'protetores').'"', false);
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
