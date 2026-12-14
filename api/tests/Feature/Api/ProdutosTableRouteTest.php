<?php

use App\Models\Categoria;
use App\Models\Produto;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('does not route the produtos table endpoint as a public product show request', function () {
    $this->getJson('/api/produtos/table?offset=0&limit=10&search=&orderColumn=title&orderDir=asc')
        ->assertUnauthorized();
});

it('serves the produtos table endpoint for authenticated users', function () {
    Sanctum::actingAs(Usuario::create([
        'nome' => 'Admin Teste',
        'email' => 'admin@example.com',
        'senha' => 'secret',
        'status_id' => 1,
        'tipo_id' => 1,
    ]));

    $this->getJson('/api/produtos/table?offset=0&limit=10&search=&orderColumn=title&orderDir=asc')
        ->assertOk()
        ->assertJsonStructure([
            'records',
            'page_count',
            'total_items',
        ]);
});

it('keeps inactive products hidden from the public show endpoint', function () {
    $categoria = Categoria::create([
        'title' => 'Categoria Teste',
        'slug' => 'categoria-teste',
        'status_id' => 1,
    ]);
    $produto = Produto::create([
        'title' => 'Produto Inativo',
        'status_id' => 2,
        'categoria_id' => $categoria->id,
    ]);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertNotFound();
});

it('requires authentication for the cadastro show endpoint', function () {
    $this->getJson('/api/produtos/cadastros/1')
        ->assertUnauthorized();
});

it('serves inactive products through the authenticated cadastro endpoint', function () {
    Sanctum::actingAs(Usuario::create([
        'nome' => 'Admin Teste',
        'email' => 'admin@example.com',
        'senha' => 'secret',
        'status_id' => 1,
        'tipo_id' => 1,
    ]));
    $categoria = Categoria::create([
        'title' => 'Categoria Teste',
        'slug' => 'categoria-teste',
        'status_id' => 1,
    ]);
    $produto = Produto::create([
        'title' => 'Produto Inativo',
        'status_id' => 2,
        'categoria_id' => $categoria->id,
    ]);

    $this->getJson("/api/produtos/cadastros/{$produto->id}")
        ->assertOk()
        ->assertJsonPath('id', $produto->id)
        ->assertJsonPath('status_id', 2);
});

it('includes segmentos on the cadastro show endpoint for the segmento multi-select', function () {
    actingAsAdmin();

    $segmento = createSegmento(['nome' => 'Revenda SP']);
    $catalog = makeCatalogProduct(['title' => 'Produto Exclusivo']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $this->getJson("/api/produtos/cadastros/{$produto->id}")
        ->assertOk()
        ->assertJsonCount(1, 'segmentos')
        ->assertJsonPath('segmentos.0.id', $segmento->id)
        ->assertJsonPath('segmentos.0.nome', 'Revenda SP');
});

it('does not leak segmentos nor segmentos_count on public catalog, detail, and favoritos (only the exclusivo flag)', function () {
    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Produto Exclusivo Publico']);
    $produto = $catalog['produto'];
    $segmento->produtos()->attach($produto->id);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    \App\Models\Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $produto->id, 'created_at' => now()]);

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonMissingPath('data.0.segmentos')
        ->assertJsonMissingPath('data.0.segmentos_count')
        ->assertJsonPath('data.0.exclusivo', true);

    $this->getJson("/api/produtos/{$produto->id}")
        ->assertOk()
        ->assertJsonMissingPath('data.segmentos')
        ->assertJsonMissingPath('data.segmentos_count')
        ->assertJsonPath('data.exclusivo', true);

    $this->getJson('/api/favoritos')
        ->assertOk()
        ->assertJsonMissingPath('data.0.segmentos_count')
        ->assertJsonPath('data.0.exclusivo', true);
});

it('a busca acha o produto pelo id, o "Cód." que o site mostra, com ou sem prefixo', function (string $termo) {
    actingAsAdmin();
    $alvo = createCatalogProduto('Kit Emblema');
    $alvo->update(['codigo' => null]);
    createCatalogProduto('Faixa Lateral');
    $termo = str_replace('N', (string) $alvo->id, $termo);

    $this->getJson('/api/produtos/table?offset=0&limit=10&orderColumn=id&orderDir=asc&search='.urlencode($termo))
        ->assertOk()
        ->assertJsonPath('total_items', 1)
        ->assertJsonPath('records.0.id', $alvo->id);
})->with(['N', 'cód. N', 'Cód N', '#N', 'código N']);

it('a busca por texto continua no título', function () {
    actingAsAdmin();
    $alvo = createCatalogProduto('Kit Emblema');
    createCatalogProduto('Faixa Lateral');

    $this->getJson('/api/produtos/table?offset=0&limit=10&orderColumn=id&orderDir=asc&search=emblema')
        ->assertOk()
        ->assertJsonPath('total_items', 1)
        ->assertJsonPath('records.0.id', $alvo->id);
});
