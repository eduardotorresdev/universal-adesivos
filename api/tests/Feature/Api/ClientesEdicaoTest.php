<?php

use App\Models\Usuario;
use App\Models\UsuarioDado;
use App\Models\UsuarioEndereco;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

// Regressões: (1) editar o Cliente no painel apagava a senha dele; (2) campos
// opcionais ausentes no payload (rg_ie, cep, ...) davam 500 em vez de virar null.

function payloadClienteMinimo(int $cidadeId, string $email): array
{
    return [
        'nome' => 'Cliente Editado',
        'email' => $email,
        'status_id' => 1,
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '111.222.333-44',
        'logradouro' => 'Rua',
        'bairro' => 'Bairro',
        'cidade_id' => $cidadeId,
    ];
}

it('editar cliente no painel preserva a senha dele', function () {
    $ec = createEstadoCidade();
    $cliente = createCliente(['senha' => 'senha-original']);
    actingAsAdmin();

    $this->putJson("/api/clientes/{$cliente->id}", payloadClienteMinimo($ec['cidade']->id, $cliente->email))
        ->assertOk();

    expect(Hash::check('senha-original', $cliente->fresh()->senha))->toBeTrue();
});

it('editar cliente no painel aceita payload sem os campos opcionais', function () {
    $ec = createEstadoCidade();
    $cliente = createCliente();
    actingAsAdmin();

    $this->putJson("/api/clientes/{$cliente->id}", payloadClienteMinimo($ec['cidade']->id, $cliente->email))
        ->assertOk();

    $this->assertDatabaseHas('usuario_dados', ['usuario_id' => $cliente->id, 'rg_ie' => null, 'whatsapp' => null]);
    $this->assertDatabaseHas('usuario_enderecos', ['usuario_id' => $cliente->id, 'cep' => null, 'logradouro' => 'Rua']);
});

it('editar cliente sem dados nem endereco cria as linhas em vez de quebrar', function () {
    $ec = createEstadoCidade();
    $cliente = createCliente();
    UsuarioDado::where('usuario_id', $cliente->id)->delete();
    UsuarioEndereco::where('usuario_id', $cliente->id)->delete();
    actingAsAdmin();

    $this->putJson("/api/clientes/{$cliente->id}", payloadClienteMinimo($ec['cidade']->id, $cliente->email))
        ->assertOk();

    expect(UsuarioDado::where('usuario_id', $cliente->id)->count())->toBe(1)
        ->and(UsuarioEndereco::where('usuario_id', $cliente->id)->count())->toBe(1);
});

it('editar pelo endpoint de clientes nao alcanca um admin', function () {
    $ec = createEstadoCidade();
    $outroAdmin = createAdminUser();
    actingAsAdmin();

    $this->putJson("/api/clientes/{$outroAdmin->id}", payloadClienteMinimo($ec['cidade']->id, 'qualquer@example.test'))
        ->assertNotFound();

    expect($outroAdmin->fresh()->tipo_id)->toBe(Usuario::TIPO_ADMIN);
});

it('cadastrar cliente no painel aceita payload sem os campos opcionais', function () {
    Mail::fake();
    $ec = createEstadoCidade();
    actingAsAdmin();

    $this->postJson('/api/clientes', payloadClienteMinimo($ec['cidade']->id, 'minimo@example.test'))
        ->assertOk();

    $this->assertDatabaseHas('usuarios', ['email' => 'minimo@example.test', 'tipo_id' => Usuario::TIPO_CLIENTE]);
});

it('perfil do app aceita payload sem os campos opcionais e sem senha', function () {
    $ec = createEstadoCidade();
    $cliente = actingAsCliente(createCliente(['senha' => 'senha-original']));

    $this->putJson('/api/perfis', payloadClienteMinimo($ec['cidade']->id, $cliente->email))
        ->assertOk();

    expect(Hash::check('senha-original', $cliente->fresh()->senha))->toBeTrue();
});

it('meus dados no site aceita payload sem os campos opcionais e sem senha', function () {
    $ec = createEstadoCidade();
    $cliente = createCliente(['senha' => 'senha-original']);
    $payload = payloadClienteMinimo($ec['cidade']->id, $cliente->email);
    unset($payload['status_id']);

    $this->actingAs($cliente)
        ->put('/meus-dados', $payload)
        ->assertRedirect(route('meus-dados'))
        ->assertSessionHasNoErrors();

    expect(Hash::check('senha-original', $cliente->fresh()->senha))->toBeTrue();
});
