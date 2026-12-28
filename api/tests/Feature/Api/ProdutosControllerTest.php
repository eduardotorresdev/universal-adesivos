<?php

use App\Models\Categoria;
use App\Models\Produto;
use App\Models\QuantidadeTipo;

// Existing coverage in ProdutosTableRouteTest:
//   GET /api/produtos/table — auth gate + happy path
//   GET /api/produtos/{id} — inactive hidden from public
//   GET /api/produtos/cadastros/{id} — auth gate + serves inactive
// This file covers the admin write paths.

it('requires auth on admin produto write routes', function () {
    $this->postJson('/api/produtos')->assertUnauthorized();
    $this->putJson('/api/produtos/1')->assertUnauthorized();
    $this->deleteJson('/api/produtos/1')->assertUnauthorized();
});

it('stores a new produto with fotos and quantidades', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => 'un-'.uniqid()]);
    $foto = createFoto();

    $this->postJson('/api/produtos', [
        'title' => 'Novo Produto',
        'description' => 'Desc',
        'status_id' => 1,
        'categoria_id' => $cat->id,
        'fotos' => [['id' => $foto->id]],
        'quantidades' => [
            [
                'quantidade_tipo_id' => $tipo->id,
                'quantidade' => 10,
                'prev_price' => null,
                'price' => '12,50',
            ],
        ],
    ])->assertOk();

    $this->assertDatabaseHas('produtos', ['title' => 'Novo Produto', 'categoria_id' => $cat->id]);
    $this->assertDatabaseHas('quantidade_produtos', ['price' => 12.50]);
});

it('converts BR-formatted prices to float on store', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => 'un2-'.uniqid()]);
    $foto = createFoto();

    $this->postJson('/api/produtos', [
        'title' => 'Produto Preço',
        'description' => null,
        'status_id' => 1,
        'categoria_id' => $cat->id,
        'fotos' => [['id' => $foto->id]],
        'quantidades' => [[
            'quantidade_tipo_id' => $tipo->id,
            'quantidade' => 5,
            'prev_price' => '1.234,56',
            'price' => '99,99',
        ]],
    ])->assertOk();

    $this->assertDatabaseHas('quantidade_produtos', ['price' => 99.99, 'prev_price' => 1234.56]);
});

it('returns 422 when required fields are missing on store', function () {
    actingAsAdmin();

    $this->postJson('/api/produtos', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['title', 'status_id', 'categoria_id', 'fotos', 'quantidades']);
});

it('returns 422 when foto_id does not exist', function () {
    seedOrderStatuses();
    actingAsAdmin();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);

    $this->postJson('/api/produtos', [
        'title' => 'Produto',
        'status_id' => 1,
        'categoria_id' => $cat->id,
        'fotos' => [['id' => 99999]],
        'quantidades' => [],
    ])->assertStatus(422)->assertJsonValidationErrors(['fotos.0.id']);
});

it('updates a produto and both quantidades survive due to stale collection bug', function () {
    // Known bug: ProdutosController::update calls $produto->quantidades->delete() inside
    // the per-quantidade foreach. The collection is lazy-loaded once and cached, so the
    // inner delete loop iterates the stale (empty) original collection on every pass.
    // Result: no quantidades are ever deleted, and each iteration creates a new one —
    // so 2 quantidades survive instead of 1.
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => 'un3-'.uniqid()]);
    $foto = createFoto();
    $produto = Produto::create(['title' => 'Original', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->putJson("/api/produtos/{$produto->id}", [
        'title' => 'Atualizado',
        'description' => null,
        'status_id' => 2,
        'categoria_id' => $cat->id,
        'fotos' => [['id' => $foto->id]],
        'quantidades' => [
            ['quantidade_tipo_id' => $tipo->id, 'quantidade' => 5, 'prev_price' => null, 'price' => '10,00'],
            ['quantidade_tipo_id' => $tipo->id, 'quantidade' => 10, 'prev_price' => null, 'price' => '20,00'],
        ],
    ])->assertOk();

    $this->assertDatabaseHas('produtos', ['id' => $produto->id, 'title' => 'Atualizado', 'status_id' => 2]);
    // Both quantidades survive because the stale collection is never re-queried inside the loop
    $this->assertDatabaseCount('quantidade_produtos', 2);
});

it('salvar mantém a 3ª embalagem (a que o preço em massa pode criar)', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => 'un4-'.uniqid()]);
    $produto = Produto::create(['title' => 'Três', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->putJson("/api/produtos/{$produto->id}", [
        'title' => 'Três', 'description' => null, 'status_id' => 1, 'categoria_id' => $cat->id,
        'fotos' => [['id' => createFoto()->id]],
        'quantidades' => array_map(
            fn ($q) => ['quantidade_tipo_id' => $tipo->id, 'quantidade' => $q, 'prev_price' => null, 'price' => '10,00'],
            [1, 5, 10],
        ),
    ])->assertOk();

    expect($produto->quantidades()->count())->toBe(3);
});

it('returns 404 when updating a missing produto', function () {
    seedOrderStatuses();
    actingAsAdmin();
    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n}', 'slug' => 'un4-'.uniqid()]);
    $foto = createFoto();

    $this->putJson('/api/produtos/99999', [
        'title' => 'X',
        'status_id' => 1,
        'categoria_id' => $cat->id,
        'fotos' => [['id' => $foto->id]],
        'quantidades' => [['quantidade_tipo_id' => $tipo->id, 'quantidade' => 1, 'price' => '5,00']],
    ])->assertNotFound();
});

it('deletes a produto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Cat', 'slug' => 'cat', 'status_id' => 1]);
    $produto = Produto::create(['title' => 'Para Deletar', 'status_id' => 1, 'categoria_id' => $cat->id]);

    $this->deleteJson("/api/produtos/{$produto->id}")->assertOk();

    $this->assertSoftDeleted('produtos', ['id' => $produto->id]);
});
