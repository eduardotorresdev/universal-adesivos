<?php

use App\Mail\AtivacaoConta;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

it('requires auth on all admin cliente routes', function () {
    $this->getJson('/api/clientes/table')->assertUnauthorized();
    $this->getJson('/api/clientes/1')->assertUnauthorized();
    $this->postJson('/api/clientes')->assertUnauthorized();
    $this->putJson('/api/clientes/1')->assertUnauthorized();
    $this->deleteJson('/api/clientes/1')->assertUnauthorized();
});

it('lists only tipo_id=2 clientes via table endpoint', function () {
    seedOrderStatuses();
    actingAsAdmin();

    createCliente();
    // Admin user should not appear
    $this->assertDatabaseCount('usuarios', 2); // admin + cliente

    $this->getJson('/api/clientes/table?offset=0&limit=10&orderColumn=id&orderDir=desc')
        ->assertOk()
        ->assertJsonPath('total_items', 1);
});

it('shows a single cliente with dados and endereco', function () {
    seedOrderStatuses();
    actingAsAdmin();

    $cliente = createCliente();

    $this->getJson("/api/clientes/{$cliente->id}")
        ->assertOk()
        ->assertJsonPath('id', $cliente->id);
});

it('returns 404 for unknown cliente id', function () {
    actingAsAdmin();

    $this->getJson('/api/clientes/99999')->assertNotFound();
});

it('creates a cliente with dados, endereco, token, and activation mail', function () {
    Mail::fake();
    seedOrderStatuses();
    $ec = createEstadoCidade();
    actingAsAdmin();

    $this->postJson('/api/clientes', [
        'nome' => 'Novo Cliente',
        'email' => 'novo@example.test',
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '111.222.333-44',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'cep' => null,
        'logradouro' => 'Rua Nova',
        'numero' => '10',
        'bairro' => 'Centro',
        'complemento' => null,
        'cidade_id' => $ec['cidade']->id,
    ])->assertOk();

    $this->assertDatabaseHas('usuarios', ['email' => 'novo@example.test', 'tipo_id' => 2]);
    $this->assertDatabaseHas('usuario_dados', ['cpf_cnpj' => '111.222.333-44']);
    $this->assertDatabaseHas('usuario_tokens', ['tipo' => 'activation']);
    Mail::assertSent(AtivacaoConta::class);
});

it('rolls back the cliente when the activation email fails (no orphan without password)', function () {
    Mail::shouldReceive('to')->andThrow(new TransportException('smtp fora'));
    seedOrderStatuses();
    $ec = createEstadoCidade();
    actingAsAdmin();

    $this->postJson('/api/clientes', [
        'nome' => 'Novo Cliente',
        'email' => 'novo@example.test',
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '111.222.333-44',
        'logradouro' => 'Rua Nova',
        'bairro' => 'Centro',
        'cidade_id' => $ec['cidade']->id,
    ])->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'não foi cadastrado'));

    $this->assertDatabaseMissing('usuarios', ['email' => 'novo@example.test']);
    $this->assertDatabaseMissing('usuario_dados', ['cpf_cnpj' => '111.222.333-44']);
    $this->assertDatabaseMissing('usuario_tokens', ['tipo' => 'activation']);
});

it('returns 422 when required fields are missing', function () {
    actingAsAdmin();

    $this->postJson('/api/clientes', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nome', 'email', 'status_id', 'tipo_pessoa', 'cpf_cnpj', 'logradouro', 'bairro', 'cidade_id']);
});

it('returns 422 when email is duplicate among clientes', function () {
    seedOrderStatuses();
    $ec = createEstadoCidade();
    $existing = createCliente(['email' => 'dup@example.test']);
    actingAsAdmin();

    $this->postJson('/api/clientes', [
        'nome' => 'Outro',
        'email' => 'dup@example.test',
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '000.000.000-00',
        'logradouro' => 'Rua',
        'bairro' => 'Bairro',
        'cidade_id' => $ec['cidade']->id,
    ])->assertStatus(422)->assertJsonValidationErrors(['email']);
});

it('updates a cliente with dados and endereco', function () {
    seedOrderStatuses();
    $ec = createEstadoCidade();
    $cliente = createCliente();
    actingAsAdmin();

    $this->putJson("/api/clientes/{$cliente->id}", [
        'nome' => 'Nome Atualizado',
        'email' => $cliente->email,
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '999.888.777-66',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'cep' => null,
        'logradouro' => 'Rua Atualizada',
        'numero' => '50',
        'bairro' => 'Bairro Novo',
        'complemento' => null,
        'cidade_id' => $ec['cidade']->id,
    ])->assertOk();

    $this->assertDatabaseHas('usuarios', ['id' => $cliente->id, 'nome' => 'Nome Atualizado']);
    $this->assertDatabaseHas('usuario_dados', ['usuario_id' => $cliente->id, 'cpf_cnpj' => '999.888.777-66']);
});

it('returns 404 when updating a missing cliente', function () {
    seedOrderStatuses();
    $ec = createEstadoCidade();
    actingAsAdmin();

    $this->putJson('/api/clientes/99999', [
        'nome' => 'X',
        'email' => 'x@test.test',
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '000',
        'logradouro' => 'Rua',
        'bairro' => 'Bairro',
        'cidade_id' => $ec['cidade']->id,
    ])->assertNotFound();
});

it('deletes a cliente', function () {
    Mail::fake();
    seedOrderStatuses();
    $admin = createAdminUser();
    $admin->assignRole(createCargoComPermissoes(['delete clientes']));
    actingAsAdmin($admin);
    $cliente = createCliente();

    $this->deleteJson("/api/clientes/{$cliente->id}")->assertOk();

    $this->assertDatabaseMissing('usuarios', ['id' => $cliente->id, 'deleted_at' => null]);
});
