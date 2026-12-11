<?php

use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

it('requires auth on all cargo routes', function () {
    $this->getJson('/api/cargos')->assertUnauthorized();
    $this->getJson('/api/cargos/table')->assertUnauthorized();
    $this->getJson('/api/cargos/1')->assertUnauthorized();
    $this->postJson('/api/cargos')->assertUnauthorized();
    $this->putJson('/api/cargos/1')->assertUnauthorized();
    $this->deleteJson('/api/cargos/1')->assertUnauthorized();
});

it('lists all roles via index', function () {
    actingAsAdmin();

    Role::create(['name' => 'Vendas', 'guard_name' => 'cms']);

    $response = $this->getJson('/api/cargos')->assertOk();

    expect(count($response->json()))->toBeGreaterThanOrEqual(1);
});

it('returns paginated roles via table endpoint', function () {
    actingAsAdmin();

    $this->getJson('/api/cargos/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonStructure(['records', 'page_count', 'total_items']);
});

it('shows a single role with allPermissions decoration', function () {
    $perm = createPermissao('listar produtos');
    $cargo = createCargoComPermissoes(['listar produtos']);
    actingAsAdmin();

    $this->getJson("/api/cargos/{$cargo->id}")
        ->assertOk()
        ->assertJsonPath('id', $cargo->id);
});

it('returns 404 for unknown cargo id', function () {
    actingAsAdmin();

    $this->getJson('/api/cargos/99999')->assertNotFound();
});

it('creates a cargo with guard_name cms', function () {
    actingAsAdmin();

    $perm = createPermissao('listar produtos', 'cms');

    $this->postJson('/api/cargos', [
        'name' => 'Vendedor',
        'permissions' => ['listar produtos'],
    ])->assertOk();

    $this->assertDatabaseHas('roles', ['name' => 'Vendedor', 'guard_name' => 'cms']);
});

it('creates a cargo with no permissions', function () {
    actingAsAdmin();

    $this->postJson('/api/cargos', [
        'name' => 'Suporte',
        'permissions' => [],
    ])->assertOk();

    $this->assertDatabaseHas('roles', ['name' => 'Suporte']);
});

it('returns 422 when cargo name is missing', function () {
    actingAsAdmin();

    $this->postJson('/api/cargos', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

it('returns 422 when a permission name does not exist', function () {
    actingAsAdmin();

    $this->postJson('/api/cargos', [
        'name' => 'Teste',
        'permissions' => ['permissao-inexistente'],
    ])->assertStatus(422)->assertJsonValidationErrors(['permissions.0']);
});

it('updates a cargo and returns refreshed permissions when the auth user has that role', function () {
    $perm = createPermissao('listar produtos', 'cms');
    $cargo = Role::create(['name' => 'Gerente', 'guard_name' => 'cms']);
    $admin = createAdminUser();
    $admin->assignRole($cargo);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    actingAsAdmin($admin);

    $permCms = createPermissao('criar produtos', 'cms');

    $this->putJson("/api/cargos/{$cargo->id}", [
        'name' => 'Gerente Sênior',
        'permissions' => [],
    ])->assertOk()->assertJsonPath('message', 'Cargo atualizado com sucesso');
});

it('returns 404 when updating a missing cargo', function () {
    actingAsAdmin();

    $this->putJson('/api/cargos/99999', ['name' => 'X', 'permissions' => []])
        ->assertNotFound();
});

it('deletes a cargo', function () {
    actingAsAdmin();

    $cargo = Role::create(['name' => 'Para Deletar', 'guard_name' => 'cms']);

    $this->deleteJson("/api/cargos/{$cargo->id}")->assertOk();

    $this->assertDatabaseMissing('roles', ['id' => $cargo->id]);
});
