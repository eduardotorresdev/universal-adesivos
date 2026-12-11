<?php

use App\Models\Banner;

it('requires auth on all admin banner routes', function () {
    $this->getJson('/api/banners/table')->assertUnauthorized();
    $this->getJson('/api/banners/1')->assertUnauthorized();
    $this->postJson('/api/banners')->assertUnauthorized();
    $this->putJson('/api/banners/1')->assertUnauthorized();
    $this->deleteJson('/api/banners/1')->assertUnauthorized();
});

it('returns paginated banners via table endpoint', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $foto = createFoto();
    $banner = Banner::create(['status_id' => 1, 'link' => 'https://example.com']);
    $banner->foto()->save($foto);

    $this->getJson('/api/banners/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items'])
        ->assertJsonPath('total_items', 1);
});

it('shows a single banner with its foto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $foto = createFoto();
    $banner = Banner::create(['status_id' => 1, 'link' => 'https://example.com']);
    $banner->foto()->save($foto);

    $this->getJson("/api/banners/{$banner->id}")
        ->assertOk()
        ->assertJsonPath('id', $banner->id);
});

it('returns 404 for unknown banner id', function () {
    actingAsAdmin();

    $this->getJson('/api/banners/99999')->assertNotFound();
});

it('creates a banner and associates the foto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $foto = createFoto();

    $this->postJson('/api/banners', [
        'foto_id' => $foto->id,
        'status_id' => 1,
        'link' => 'https://example.com',
    ])->assertOk();

    $this->assertDatabaseHas('banners', ['status_id' => 1, 'link' => 'https://example.com']);
    $this->assertDatabaseHas('fotos', ['id' => $foto->id, 'foto_type' => Banner::class]);
});

it('returns 422 when creating a banner with missing required fields', function () {
    actingAsAdmin();

    $this->postJson('/api/banners', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['foto_id', 'status_id']);
});

it('returns 422 when foto_id does not exist', function () {
    actingAsAdmin();

    $this->postJson('/api/banners', [
        'foto_id' => 99999,
        'status_id' => 1,
    ])->assertStatus(422)->assertJsonValidationErrors(['foto_id']);
});

it('updates a banner and reassigns its foto', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $foto1 = createFoto();
    $foto2 = createFoto(['path' => 'fotos/other.jpg']);
    $banner = Banner::create(['status_id' => 1, 'link' => 'https://old.com']);
    $banner->foto()->save($foto1);

    $this->putJson("/api/banners/{$banner->id}", [
        'foto_id' => $foto2->id,
        'status_id' => 2,
        'link' => 'https://new.com',
    ])->assertOk();

    $this->assertDatabaseHas('banners', ['id' => $banner->id, 'link' => 'https://new.com', 'status_id' => 2]);
    $this->assertDatabaseHas('fotos', ['id' => $foto2->id, 'foto_type' => Banner::class, 'foto_id' => $banner->id]);
});

it('returns 404 when updating a missing banner', function () {
    actingAsAdmin();
    $foto = createFoto();

    $this->putJson('/api/banners/99999', [
        'foto_id' => $foto->id,
        'status_id' => 1,
    ])->assertNotFound();
});

it('deletes a banner', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $banner = Banner::create(['status_id' => 1]);

    $this->deleteJson("/api/banners/{$banner->id}")->assertOk();

    $this->assertDatabaseMissing('banners', ['id' => $banner->id, 'deleted_at' => null]);
});
