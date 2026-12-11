<?php

use App\Mail\AtivacaoConta;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

it('requires auth on all usuario routes', function () {
    $this->getJson('/api/usuarios')->assertUnauthorized();
    $this->getJson('/api/usuarios/table')->assertUnauthorized();
    $this->getJson('/api/usuarios/1')->assertUnauthorized();
    $this->postJson('/api/usuarios')->assertUnauthorized();
    $this->putJson('/api/usuarios/1')->assertUnauthorized();
    $this->deleteJson('/api/usuarios/1')->assertUnauthorized();
});

it('index returns tipo_id=2 clientes (known controller inconsistency)', function () {
    seedOrderStatuses();
    actingAsAdmin();
    createCliente();

    $response = $this->getJson('/api/usuarios')->assertOk();
    $tipoIds = collect($response->json())->pluck('tipo_id')->unique()->values();

    expect($tipoIds->all())->toBe([2]);
});

it('table returns only tipo_id=1 admins', function () {
    seedOrderStatuses();
    actingAsAdmin();
    createCliente();

    $response = $this->getJson('/api/usuarios/table?offset=0&limit=20&orderColumn=id&orderDir=desc')
        ->assertOk();

    $records = collect($response->json('records'));
    expect($records->pluck('tipo_id')->unique()->values()->all())->toBe([1]);
});

it('shows a single usuario with cargo_id from first assigned role', function () {
    seedOrderStatuses();
    $admin = createAdminUser();
    actingAsAdmin($admin);

    $role = $admin->roles->first();

    $this->getJson("/api/usuarios/{$admin->id}")
        ->assertOk()
        ->assertJsonPath('id', $admin->id)
        ->assertJsonPath('cargo_id', $role->id);
});

it('returns 404 for unknown usuario id', function () {
    actingAsAdmin();

    $this->getJson('/api/usuarios/99999')->assertNotFound();
});

it('creates an admin usuario with role, activation token, and email', function () {
    Mail::fake();
    seedOrderStatuses();
    $cargo = Role::create(['name' => 'Vendas', 'guard_name' => 'cms']);
    actingAsAdmin();

    $this->postJson('/api/usuarios', [
        'nome' => 'Novo Admin',
        'email' => 'novo.admin@example.test',
        'status_id' => 1,
        'cargo_id' => $cargo->id,
    ])->assertOk();

    $this->assertDatabaseHas('usuarios', ['email' => 'novo.admin@example.test', 'tipo_id' => 1]);
    $this->assertDatabaseHas('usuario_tokens', ['tipo' => 'activation']);
    Mail::assertSent(AtivacaoConta::class);
});

it('rolls back the admin usuario when the activation email fails', function () {
    Mail::shouldReceive('to')->andThrow(new TransportException('smtp fora'));
    seedOrderStatuses();
    $cargo = Role::create(['name' => 'Vendas', 'guard_name' => 'cms']);
    actingAsAdmin();

    $this->postJson('/api/usuarios', [
        'nome' => 'Novo Admin',
        'email' => 'novo.admin@example.test',
        'status_id' => 1,
        'cargo_id' => $cargo->id,
    ])->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'não foi cadastrado'));

    $this->assertDatabaseMissing('usuarios', ['email' => 'novo.admin@example.test']);
    $this->assertDatabaseMissing('usuario_tokens', ['tipo' => 'activation']);
});

it('returns 422 when required fields are missing on create', function () {
    actingAsAdmin();

    $this->postJson('/api/usuarios', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nome', 'email', 'cargo_id', 'status_id']);
});

it('returns 422 when email is duplicate among admins', function () {
    seedOrderStatuses();
    $existing = createAdminUser(['email' => 'dup@admin.test']);
    $cargo = $existing->roles->first();
    actingAsAdmin();

    $this->postJson('/api/usuarios', [
        'nome' => 'Outro',
        'email' => 'dup@admin.test',
        'status_id' => 1,
        'cargo_id' => $cargo->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['email']);
});

it('updates another admin with status and cargo required', function () {
    seedOrderStatuses();
    $other = createAdminUser();
    $cargo = $other->roles->first();
    actingAsAdmin();

    $this->putJson("/api/usuarios/{$other->id}", [
        'nome' => 'Atualizado',
        'email' => $other->email,
        'status_id' => 2,
        'cargo_id' => $cargo->id,
    ])->assertOk()
        ->assertJsonPath('message', 'Usuário atualizado com sucesso');
});

it('self-update does not require status_id and returns user block', function () {
    seedOrderStatuses();
    $admin = actingAsAdmin();

    $this->putJson("/api/usuarios/{$admin->id}", [
        'nome' => 'Eu Mesmo',
        'email' => $admin->email,
    ])->assertOk()
        ->assertJsonStructure(['message', 'user']);
});

it('returns 404 when updating a missing usuario', function () {
    seedOrderStatuses();
    $cargo = Role::create(['name' => 'X', 'guard_name' => 'cms']);
    actingAsAdmin();

    $this->putJson('/api/usuarios/99999', [
        'nome' => 'X',
        'email' => 'x@test.test',
        'status_id' => 1,
        'cargo_id' => $cargo->id,
    ])->assertNotFound();
});

it('deletes a usuario', function () {
    seedOrderStatuses();
    $other = createAdminUser();
    actingAsAdmin();

    $this->deleteJson("/api/usuarios/{$other->id}")->assertOk();

    $this->assertDatabaseMissing('usuarios', ['id' => $other->id, 'deleted_at' => null]);
});
