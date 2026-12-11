<?php

use App\Models\Categoria;

it('requires auth on all admin categoria routes', function () {
    $this->getJson('/api/categorias/table')->assertUnauthorized();
    $this->getJson('/api/categorias/cadastros')->assertUnauthorized();
    $this->getJson('/api/categorias/1')->assertUnauthorized();
    $this->postJson('/api/categorias')->assertUnauthorized();
    $this->putJson('/api/categorias/1')->assertUnauthorized();
    $this->deleteJson('/api/categorias/1')->assertUnauthorized();
});

it('returns paginated categorias via table endpoint', function () {
    seedOrderStatuses();
    actingAsAdmin();

    Categoria::create(['title' => 'Adesivos', 'slug' => 'adesivos', 'status_id' => 1]);

    $this->getJson('/api/categorias/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single categoria', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Capas', 'slug' => 'capas', 'status_id' => 1]);

    $this->getJson("/api/categorias/{$cat->id}")
        ->assertOk()
        ->assertJsonPath('id', $cat->id);
});

it('returns 404 for unknown categoria id', function () {
    actingAsAdmin();

    $this->getJson('/api/categorias/99999')->assertNotFound();
});

it('creates a categoria and slugifies the title', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $foto = createFoto();

    $this->postJson('/api/categorias', [
        'title' => 'Adesivos Moto',
        'foto_id' => $foto->id,
        'status_id' => 1,
    ])->assertOk();

    $this->assertDatabaseHas('categorias', ['title' => 'Adesivos Moto', 'slug' => 'adesivos-moto']);
    $this->assertDatabaseHas('fotos', ['id' => $foto->id, 'foto_type' => Categoria::class]);
});

it('returns 422 when title is not unique on create', function () {
    seedOrderStatuses();
    actingAsAdmin();

    Categoria::create(['title' => 'Duplicado', 'slug' => 'duplicado', 'status_id' => 1]);
    $foto = createFoto();

    $this->postJson('/api/categorias', [
        'title' => 'Duplicado',
        'foto_id' => $foto->id,
        'status_id' => 1,
    ])->assertStatus(422)->assertJsonValidationErrors(['title']);
});

it('returns 422 when required fields are missing', function () {
    actingAsAdmin();

    $this->postJson('/api/categorias', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['title', 'foto_id', 'status_id']);
});

it('updates a categoria and keeps the same title without unique error', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Original', 'slug' => 'original', 'status_id' => 1]);
    $foto = createFoto();

    $this->putJson("/api/categorias/{$cat->id}", [
        'title' => 'Original',
        'foto_id' => $foto->id,
        'status_id' => 2,
    ])->assertOk();

    $this->assertDatabaseHas('categorias', ['id' => $cat->id, 'status_id' => 2]);
});

it('returns 404 when updating a missing categoria', function () {
    actingAsAdmin();
    $foto = createFoto();

    $this->putJson('/api/categorias/99999', [
        'title' => 'Nova',
        'foto_id' => $foto->id,
        'status_id' => 1,
    ])->assertNotFound();
});

it('deletes a categoria', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cat = Categoria::create(['title' => 'Para Deletar', 'slug' => 'para-deletar', 'status_id' => 1]);

    $this->deleteJson("/api/categorias/{$cat->id}")->assertOk();

    $this->assertDatabaseMissing('categorias', ['id' => $cat->id, 'deleted_at' => null]);
});

it('lists all categorias for the CMS forms, including inactive ones', function () {
    actingAsAdmin();

    Categoria::create(['title' => 'Ativa', 'slug' => 'ativa', 'status_id' => 1]);
    Categoria::create(['title' => 'Inativa', 'slug' => 'inativa', 'status_id' => 2]);

    $this->getJson('/api/categorias/cadastros')
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.title', 'Ativa')
        ->assertJsonPath('1.title', 'Inativa');

    $this->getJson('/api/categorias')->assertOk()->assertJsonCount(1, 'data');
});

it('recusa categoria cujo slug já existe com outro título', function () {
    actingAsAdmin();
    Categoria::create(['title' => 'Faixa Adesiva', 'slug' => 'faixa-adesiva', 'status_id' => 1]);
    $foto = createFoto();

    $this->postJson('/api/categorias', ['title' => 'Faixa-adesiva', 'foto_id' => $foto->id, 'status_id' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['title']);
    expect(Categoria::where('slug', 'faixa-adesiva')->count())->toBe(1);
});
