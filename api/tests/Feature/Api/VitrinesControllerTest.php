<?php

use App\Models\Banner;
use App\Models\Categoria;
use App\Models\Produto;
use App\Models\QuantidadeTipo;

it('returns only active banners with foto', function () {
    seedOrderStatuses();

    $foto = createFoto();
    $active = Banner::create(['status_id' => 1, 'link' => 'https://a.com']);
    $active->foto()->save($foto);

    $foto2 = createFoto(['path' => 'fotos/b.jpg']);
    $inactive = Banner::create(['status_id' => 2]);
    $inactive->foto()->save($foto2);

    $this->getJson('/api/banners')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $active->id);
});

it('paginates produtos with default per_page of 20', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);

    for ($i = 1; $i <= 25; $i++) {
        Produto::create(['title' => "Produto $i", 'status_id' => 1, 'categoria_id' => $cat->id]);
    }

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.total', 25);
});

it('respects custom per_page capped at 100', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    Produto::create(['title' => 'P1', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 5);

    // per_page > 100 should be capped to 100
    $this->getJson('/api/produtos?per_page=9999')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

it('filters products by categoria_id', function () {
    seedOrderStatuses();
    $cat1 = Categoria::create(['title' => 'Cat1', 'slug' => 'cat1', 'status_id' => 1]);
    $cat2 = Categoria::create(['title' => 'Cat2', 'slug' => 'cat2', 'status_id' => 1]);

    $p1 = Produto::create(['title' => 'Prod Cat1', 'status_id' => 1, 'categoria_id' => $cat1->id]);
    Produto::create(['title' => 'Prod Cat2', 'status_id' => 1, 'categoria_id' => $cat2->id]);

    $this->getJson("/api/produtos?categoria_id={$cat1->id}")
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $p1->id);
});

it('filters products by categoria_slug', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Capas', 'slug' => 'capas-moto', 'status_id' => 1]);
    $p = Produto::create(['title' => 'Capa X', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?categoria_slug=capas-moto')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $p->id);
});

it('filters products by search term', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $match = Produto::create(['title' => 'Adesivo Titan', 'status_id' => 1, 'categoria_id' => $cat->id]);
    Produto::create(['title' => 'Protetor Fan', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?search=Titan')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $match->id);
});

it('matches all title tokens in any order (multiword search)', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $match = Produto::create(['title' => 'Capa de banco preta', 'status_id' => 1, 'categoria_id' => $cat->id]);
    Produto::create(['title' => 'Tapete vermelho', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?search='.urlencode('preta banco'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $match->id);
});

it('requires every token to match (excludes partial multiword matches)', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    Produto::create(['title' => 'Capa de banco preta', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?search='.urlencode('banco vermelho'))
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('matches a product by its numeric code (id)', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $produto = Produto::create(['title' => 'Produto sem o numero no titulo', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson('/api/produtos?search='.$produto->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $produto->id);

    $this->getJson('/api/produtos?search='.urlencode('Cód. '.$produto->id))
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $produto->id);
});

it('combines title-token AND with code OR (union)', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $porCodigo = Produto::create(['title' => 'Outro produto', 'status_id' => 1, 'categoria_id' => $cat->id]);
    $porTitulo = Produto::create(['title' => 'Adesivo '.$porCodigo->id, 'status_id' => 1, 'categoria_id' => $cat->id]);

    // search "<id>": title LIKE %<id>% casa porTitulo, OR id=<id> casa porCodigo → 2 resultados
    $this->getJson('/api/produtos?search='.$porCodigo->id)
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('scope=promocoes returns only products with a prev_price', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n} uns', 'slug' => 'un-'.uniqid()]);

    $promo = Produto::create(['title' => 'Promo', 'status_id' => 1, 'categoria_id' => $cat->id]);
    $promo->quantidades()->create(['quantidade_tipo_id' => $tipo->id, 'quantidade' => 1, 'prev_price' => 20.00, 'price' => 15.00]);

    $regular = Produto::create(['title' => 'Regular', 'status_id' => 1, 'categoria_id' => $cat->id]);
    $regular->quantidades()->create(['quantidade_tipo_id' => $tipo->id, 'quantidade' => 1, 'prev_price' => null, 'price' => 10.00]);

    $this->getJson('/api/produtos?scope=promocoes')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $promo->id);
});

it('scope=lancamentos orders products by created_at desc', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $old = Produto::create(['title' => 'Velho', 'status_id' => 1, 'categoria_id' => $cat->id]);
    // SQLite has second-level timestamp precision; force an older created_at to guarantee order
    \DB::table('produtos')->where('id', $old->id)->update(['created_at' => now()->subSeconds(10)]);
    $new = Produto::create(['title' => 'Novo', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $response = $this->getJson('/api/produtos?scope=lancamentos')->assertOk();

    expect($response->json('data.0.id'))->toBe($new->id);
});

it('sort=codigo orders products by id asc', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    Produto::create(['title' => 'B', 'status_id' => 1, 'categoria_id' => $cat->id]);
    Produto::create(['title' => 'A', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $response = $this->getJson('/api/produtos?sort=codigo')->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->values();

    expect($ids[0])->toBeLessThan($ids[1]);
});

// #106: o app mandava "Menor/Maior preço" e a API ignorava.
function produtosComPrecos(): array
{
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat-preco', 'status_id' => 1]);
    $tipo = \App\Models\QuantidadeTipo::create(['title' => 'Unidade', 'template' => '1 unidade', 'template_plural' => '{n} unidades', 'slug' => 'un-preco']);
    $criar = function (string $title, array $precos) use ($cat, $tipo) {
        $p = Produto::create(['title' => $title, 'status_id' => 1, 'categoria_id' => $cat->id]);
        foreach ($precos as $preco) {
            $p->quantidades()->create(['price' => $preco, 'quantidade' => 1, 'quantidade_tipo_id' => $tipo->id]);
        }

        return $p;
    };

    return [
        'cat' => $cat,
        // O menor preço entre as embalagens decide: Médio vale 20 (não 90).
        'medio' => $criar('Médio', [90, 20]),
        'barato' => $criar('Barato', [5.5]),
        'caro' => $criar('Caro', [150, 80]),
        'sem' => $criar('Sem embalagem', []),
    ];
}

it('sort=preco ordena pelo menor preço entre as embalagens, sem embalagem por último', function () {
    $p = produtosComPrecos();

    $titulos = collect($this->getJson('/api/produtos?sort=preco')->assertOk()->json('data'))->pluck('title')->all();

    expect($titulos)->toBe(['Barato', 'Médio', 'Caro', 'Sem embalagem']);
});

it('sort=-preco ordena do maior para o menor, sem embalagem por último', function () {
    produtosComPrecos();

    $resp = $this->getJson('/api/produtos?sort=-preco')->assertOk();

    expect(collect($resp->json('data'))->pluck('title')->all())->toBe(['Caro', 'Médio', 'Barato', 'Sem embalagem'])
        ->and($resp->json('meta.total'))->toBe(4);
});

it('a listagem do nó da árvore também ordena por preço', function () {
    $p = produtosComPrecos();

    $titulos = collect($this->getJson("/api/categorias/{$p['cat']->id}/produtos?sort=-preco")->assertOk()->json('data'))->pluck('title')->all();

    expect($titulos)->toBe(['Caro', 'Médio', 'Barato', 'Sem embalagem']);
});

it('excludes products from inactive categorias', function () {
    seedOrderStatuses();
    $activeCat = Categoria::create(['title' => 'Ativa', 'slug' => 'ativa', 'status_id' => 1]);
    $inactiveCat = Categoria::create(['title' => 'Inativa', 'slug' => 'inativa', 'status_id' => 2]);

    Produto::create(['title' => 'Produto Ativo', 'status_id' => 1, 'categoria_id' => $activeCat->id]);
    Produto::create(['title' => 'Produto Inativo Cat', 'status_id' => 1, 'categoria_id' => $inactiveCat->id]);

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('shows a single active product by id', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $produto = Produto::create(['title' => 'Ativo', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $produto->id);
});

it('returns 404 for inactive product via public show', function () {
    seedOrderStatuses();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $produto = Produto::create(['title' => 'Inativo', 'status_id' => 2, 'categoria_id' => $cat->id]);

    $this->getJson("/api/produtos/{$produto->id}")->assertNotFound();
});

it('includes the eager-loaded foto in the banner response', function () {
    seedOrderStatuses();
    $foto = createFoto();
    $banner = Banner::create(['status_id' => 1, 'link' => 'https://a.com']);
    $banner->foto()->save($foto);

    $response = $this->getJson('/api/banners')->assertOk();

    expect($response->json('data.0.foto'))->toHaveKeys(['id', 'url', 'thumb_url'])
        ->and($response->json('data.0.foto.id'))->toBe($foto->id);
});

it('includes categoria, fotos, and quantidades relationships in the product listing', function () {
    $catalog = makeCatalogProduct(['foto' => true]);

    $response = $this->getJson('/api/produtos')->assertOk();

    expect($response->json('data.0.categoria'))->toHaveKeys(['id', 'title'])
        ->and($response->json('data.0.fotos'))->toHaveCount(1)
        ->and($response->json('data.0.fotos.0'))->toHaveKeys(['id', 'url', 'thumb_url'])
        ->and($response->json('data.0.quantidades'))->toHaveCount(1)
        ->and($response->json('data.0.quantidades.0'))->toHaveKeys(['id', 'price', 'quantidade']);
});

it('includes categoria, fotos, and quantidades on the public product show endpoint', function () {
    $catalog = makeCatalogProduct(['foto' => true]);

    $response = $this->getJson("/api/produtos/{$catalog['produto']->id}")->assertOk();

    expect($response->json('data.categoria'))->toHaveKeys(['id', 'title'])
        ->and($response->json('data.fotos'))->toHaveCount(1)
        ->and($response->json('data.fotos.0'))->toHaveKeys(['id', 'url', 'thumb_url'])
        ->and($response->json('data.quantidades'))->toHaveCount(1)
        ->and($response->json('data.quantidades.0'))->toHaveKeys(['id', 'price', 'quantidade']);
});

it('excludes soft-deleted products from the public catalog listing', function () {
    $catalog = makeCatalogProduct();
    $catalog['produto']->delete();

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('returns 404 for a soft-deleted product on the public show endpoint', function () {
    $catalog = makeCatalogProduct();
    $id = $catalog['produto']->id;
    $catalog['produto']->delete();

    $this->getJson("/api/produtos/{$id}")->assertNotFound();
});

// ---------------------------------------------------------------------------
// Categoria só com produtos exclusivos (#181): carrossel do site (a vitrine pública da API saiu, ADR 0022)
// ---------------------------------------------------------------------------

it('esconde do visitante e do cliente sem acesso a categoria cujos produtos são todos exclusivos', function () {
    $exclusiva = makeCatalogProduct(['categoria_title' => 'Adesivos de moto', 'title' => 'Adesivo Titan']);
    $aberta = makeCatalogProduct(['categoria_title' => 'Capas', 'title' => 'Capa Bros']);
    Categoria::create(['title' => 'Vazia', 'slug' => 'vazia', 'status_id' => 1]);

    $segmento = createSegmento();
    $segmento->produtos()->attach($exclusiva['produto']->id);

    // Visitante: some a exclusiva; a vazia e a aberta continuam.
    $vitrine = fn ($cliente = null) => app(\App\Services\CategoriaArvoreService::class)->vitrineDoSite($cliente)->pluck('title')->sort()->values()->all();
    expect($vitrine())->toBe(['Capas', 'Vazia']);

    // Cliente fora do segmento: idem.
    $cliente = actingAsCliente();
    expect($vitrine($cliente))->toBe(['Capas', 'Vazia']);

    // Cliente do segmento: vê a categoria.
    $segmento->clientes()->attach($cliente->id);
    expect($vitrine($cliente->fresh()))->toBe(['Adesivos de moto', 'Capas', 'Vazia']);
});

it('mantém visível a categoria que mistura produto aberto e exclusivo', function () {
    $mista = makeCatalogProduct(['categoria_title' => 'Mista', 'title' => 'Exclusivo']);
    Produto::create(['title' => 'Aberto', 'status_id' => 1, 'categoria_id' => $mista['categoria']->id]);
    createSegmento()->produtos()->attach($mista['produto']->id);

    expect(app(\App\Services\CategoriaArvoreService::class)->vitrineDoSite(null)->pluck('title')->all())->toBe(['Mista']);
});

// shortcut: alias p/ app vc≤15, remover estes testes junto com a rota

it('[alias vc≤15 GET /api/categorias] returns only active categorias ordered by title', function () {
    seedOrderStatuses();

    Categoria::create(['title' => 'Zebra', 'slug' => 'zebra', 'status_id' => 1]);
    Categoria::create(['title' => 'Abacaxi', 'slug' => 'abacaxi', 'status_id' => 1]);
    Categoria::create(['title' => 'Inativa', 'slug' => 'inativa', 'status_id' => 2]);

    $this->getJson('/api/categorias')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Abacaxi')
        ->assertJsonPath('data.1.title', 'Zebra');
});

it('[alias vc≤15 GET /api/categorias] includes slug and the eager-loaded foto in the categoria response', function () {
    seedOrderStatuses();
    $foto = createFoto();
    $cat = Categoria::create(['title' => 'Capas', 'slug' => 'capas', 'status_id' => 1]);
    $cat->foto()->save($foto);

    $response = $this->getJson('/api/categorias')->assertOk();

    expect($response->json('data.0.slug'))->toBe('capas')
        ->and($response->json('data.0.foto'))->toHaveKeys(['id', 'url'])
        ->and($response->json('data.0.foto.id'))->toBe($foto->id);
});

it('[alias vc≤15 GET /api/categorias] esconde do visitante e do cliente sem acesso a categoria cujos produtos são todos exclusivos', function () {
    $exclusiva = makeCatalogProduct(['categoria_title' => 'Adesivos de moto', 'title' => 'Adesivo Titan']);
    $aberta = makeCatalogProduct(['categoria_title' => 'Capas', 'title' => 'Capa Bros']);
    Categoria::create(['title' => 'Vazia', 'slug' => 'vazia', 'status_id' => 1]);

    $segmento = createSegmento();
    $segmento->produtos()->attach($exclusiva['produto']->id);

    // Visitante: some a exclusiva; a vazia e a aberta continuam.
    $titulos = collect($this->getJson('/api/categorias')->assertOk()->json('data'))->pluck('title')->all();
    expect($titulos)->toBe(['Capas', 'Vazia']);

    // Cliente fora do segmento: idem.
    $cliente = actingAsCliente();
    expect(collect($this->getJson('/api/categorias')->json('data'))->pluck('title')->all())->toBe(['Capas', 'Vazia']);

    // Cliente do segmento: vê a categoria.
    $segmento->clientes()->attach($cliente->id);
    expect(collect($this->getJson('/api/categorias')->json('data'))->pluck('title')->all())
        ->toBe(['Adesivos de moto', 'Capas', 'Vazia']);
});

it('[alias vc≤15 GET /api/categorias] mantém visível a categoria que mistura produto aberto e exclusivo', function () {
    $mista = makeCatalogProduct(['categoria_title' => 'Mista', 'title' => 'Exclusivo']);
    Produto::create(['title' => 'Aberto', 'status_id' => 1, 'categoria_id' => $mista['categoria']->id]);
    createSegmento()->produtos()->attach($mista['produto']->id);

    $this->getJson('/api/categorias')->assertOk()->assertJsonPath('data.0.title', 'Mista');
});
