<?php

use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;

// #159 — um Cliente (e um admin) por e-mail, garantido no banco via a coluna gerada
// `email_ativo` (lower/trim; NULL quando soft-deletado) + unique(email_ativo, tipo_id).

function payloadNovoCliente(int $cidadeId, string $email): array
{
    return [
        'nome' => 'Outro',
        'email' => $email,
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '000.000.000-00',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'cep' => null,
        'logradouro' => 'Rua',
        'numero' => null,
        'bairro' => 'Bairro',
        'complemento' => null,
        'cidade_id' => $cidadeId,
    ];
}

it('banco barra dois clientes ativos com o mesmo e-mail, ignorando caixa e espacos', function () {
    createCliente(['email' => 'dup@example.test']);

    expect(fn () => Usuario::create([
        'tipo_id' => Usuario::TIPO_CLIENTE,
        'status_id' => 1,
        'nome' => 'Duplicado',
        'email' => '  DUP@Example.test ',
    ]))->toThrow(QueryException::class);
});

it('banco permite reusar o e-mail de um cliente soft-deletado', function () {
    createCliente(['email' => 'reuso@example.test'])->delete();

    $novo = createCliente(['email' => 'reuso@example.test']);

    expect($novo->exists)->toBeTrue();
});

it('banco barra restaurar cliente cujo e-mail ja foi reusado', function () {
    $antigo = createCliente(['email' => 'restore@example.test']);
    $antigo->delete();
    createCliente(['email' => 'restore@example.test']);

    expect(fn () => $antigo->restore())->toThrow(QueryException::class);
});

it('banco permite admin e cliente com o mesmo e-mail', function () {
    createCliente(['email' => 'compartilhado@example.test']);

    $admin = Usuario::create([
        'tipo_id' => Usuario::TIPO_ADMIN,
        'status_id' => 1,
        'nome' => 'Admin',
        'email' => 'compartilhado@example.test',
    ]);

    expect($admin->exists)->toBeTrue();
});

it('cadastro de cliente rejeita e-mail duplicado com caixa e espacos diferentes', function () {
    $ec = createEstadoCidade();
    createCliente(['email' => 'dup@example.test']);
    actingAsAdmin();

    $this->postJson('/api/clientes', payloadNovoCliente($ec['cidade']->id, ' Dup@Example.TEST '))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

it('cadastro de cliente aceita e-mail de cliente soft-deletado e grava normalizado', function () {
    Mail::fake();
    $ec = createEstadoCidade();
    createCliente(['email' => 'excluido@example.test'])->delete();
    actingAsAdmin();

    $this->postJson('/api/clientes', payloadNovoCliente($ec['cidade']->id, ' Excluido@Example.test '))
        ->assertOk();

    $this->assertDatabaseHas('usuarios', [
        'email' => 'excluido@example.test',
        'tipo_id' => Usuario::TIPO_CLIENTE,
        'deleted_at' => null,
    ]);
});

it('meus dados (perfil do app) rejeita e-mail de outro cliente com caixa diferente', function () {
    createCliente(['email' => 'ocupado@example.test']);
    $cliente = createCliente();

    $this->actingAs($cliente, 'sanctum')
        ->putJson('/api/perfis', ['email' => 'OCUPADO@example.test'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});
