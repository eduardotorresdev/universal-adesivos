<?php

use App\Models\Banner;
use App\Models\Foto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();
    // ImageMagick is not available in CI/local; override to GD for the upload tests
    app()->bind('image', fn () => new \Intervention\Image\ImageManager(['driver' => 'gd']));
});

it('requires auth on foto routes', function () {
    $this->postJson('/api/fotos')->assertUnauthorized();
    $this->deleteJson('/api/fotos/1')->assertUnauthorized();
});

it('uploads a foto and returns id, url, and hash', function () {
    actingAsAdmin();

    $file = UploadedFile::fake()->image('test.png', 200, 200);

    $this->postJson('/api/fotos', [
        'foto' => $file,
        'width' => 200,
        'height' => 200,
    ])->assertOk()
        ->assertJsonStructure(['id', 'url', 'thumb_url', 'hash']);

    $this->assertDatabaseCount('fotos', 1);
});

it('uploads a foto with a custom namespace', function () {
    actingAsAdmin();

    $file = UploadedFile::fake()->image('banner.png', 100, 100);

    $response = $this->postJson('/api/fotos', [
        'foto' => $file,
        'width' => 100,
        'height' => 100,
        'namespace' => 'banners',
    ])->assertOk();

    $foto = Foto::find($response->json('id'));
    expect(str_starts_with($foto->path, 'banners/'))->toBeTrue();
});

it('returns 422 when foto is missing', function () {
    actingAsAdmin();

    $this->postJson('/api/fotos', ['width' => 100, 'height' => 100])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['foto']);
});

it('returns 422 when width or height are missing', function () {
    actingAsAdmin();

    $file = UploadedFile::fake()->image('x.png', 50, 50);

    $this->postJson('/api/fotos', ['foto' => $file])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['width', 'height']);
});

it('returns 422 when style is invalid', function () {
    actingAsAdmin();

    $file = UploadedFile::fake()->image('x.png', 100, 100);

    $this->postJson('/api/fotos', [
        'foto' => $file,
        'width' => 100,
        'height' => 100,
        'style' => 'stretch',
    ])->assertStatus(422)->assertJsonValidationErrors(['style']);
});

it('deletes a foto with no relationship', function () {
    actingAsAdmin();
    $foto = createFoto();

    $this->deleteJson("/api/fotos/{$foto->id}")->assertOk();

    $this->assertSoftDeleted('fotos', ['id' => $foto->id]);
});

it('deletes a foto that has a banner relationship due to known morphTo bug', function () {
    // Known bug: Foto::Banner() uses morphTo(Banner::class), which resolves using the
    // wrong column names, so hasRelationship() always returns false for banner fotos.
    // Banner-associated fotos are therefore always soft-deleted when destroy is called.
    seedOrderStatuses();
    actingAsAdmin();

    $foto = createFoto();
    $banner = Banner::create(['status_id' => 1]);
    $banner->foto()->save($foto);

    $this->deleteJson("/api/fotos/{$foto->id}")->assertOk();

    $this->assertSoftDeleted('fotos', ['id' => $foto->id]);
});
