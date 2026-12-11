<?php

// Helper to build a minimal valid profile update payload
function clientePerfilPayload(array $overrides = []): array
{
    $ec = createEstadoCidade();

    return array_merge([
        'tipo_pessoa' => 1,
        'cpf_cnpj' => '123.456.789-00',
        'rg_ie' => null,
        'contato' => null,
        'telefone' => null,
        'whatsapp' => null,
        'logradouro' => 'Rua Teste',
        'numero' => '100',
        'bairro' => 'Bairro',
        'complemento' => null,
        'cidade_id' => $ec['cidade']->id,
        'cep' => null,
    ], $overrides);
}

it('requires auth on profile routes', function () {
    $this->getJson('/api/perfis')->assertUnauthorized();
    $this->putJson('/api/perfis')->assertUnauthorized();
});

it('returns the authenticated cliente profile with dados and endereco', function () {
    actingAsCliente();

    $this->getJson('/api/perfis')
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'nome', 'email', 'dados', 'endereco']]);
});

it('updates account fields and returns the refreshed profile', function () {
    $cliente = actingAsCliente();

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => 'Nome Atualizado',
        'email' => $cliente->email,
    ]))->assertOk()
        ->assertJsonPath('data.nome', 'Nome Atualizado');
});

it('does not update senha when the field is empty', function () {
    $cliente = actingAsCliente();
    $original = $cliente->fresh()->senha;

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => $cliente->email,
        'senha' => '',
    ]))->assertOk();

    expect($cliente->fresh()->senha)->toBe($original);
});

it('updates senha when the field is provided and confirmed', function () {
    $cliente = actingAsCliente();

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => $cliente->email,
        'senha' => 'novasenha123',
        'senha_confirmation' => 'novasenha123',
    ]))->assertOk();

    expect(\Illuminate\Support\Facades\Hash::check('novasenha123', $cliente->fresh()->senha))->toBeTrue();
});

it('returns 422 when required fields are missing on update', function () {
    actingAsCliente();

    $this->putJson('/api/perfis', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nome', 'email', 'tipo_pessoa', 'cpf_cnpj', 'logradouro', 'bairro', 'cidade_id']);
});

it('allows reusing the same email on self-update', function () {
    $cliente = actingAsCliente();

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => $cliente->email,
    ]))->assertOk();
});

it('returns 422 when email is already taken by another cliente', function () {
    $other = createCliente(['email' => 'other@example.test']);
    $cliente = actingAsCliente();

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => 'other@example.test',
    ]))->assertStatus(422)->assertJsonValidationErrors(['email']);
});

it('cria dados e endereco quando cliente nao tinha', function () {
    // Cliente cru, sem linhas dados/endereco (regressão do crash D3).
    seedOrderStatuses();
    $cliente = \App\Models\Usuario::create([
        'tipo_id' => 2,
        'status_id' => 1,
        'nome' => 'Sem Perfil',
        'email' => 'semperfil@example.test',
        'senha' => 'secret123',
    ]);
    \Laravel\Sanctum\Sanctum::actingAs($cliente);

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => $cliente->email,
    ]))->assertOk();

    $this->assertDatabaseHas('usuario_dados', ['usuario_id' => $cliente->id]);
    $this->assertDatabaseHas('usuario_enderecos', ['usuario_id' => $cliente->id]);
});

it('atualiza dados e endereco existentes sem duplicar linha', function () {
    $cliente = actingAsCliente();

    $this->putJson('/api/perfis', clientePerfilPayload([
        'nome' => $cliente->nome,
        'email' => $cliente->email,
        'whatsapp' => '99999-0000',
        'logradouro' => 'Rua Nova',
    ]))->assertOk();

    expect(\App\Models\UsuarioDado::where('usuario_id', $cliente->id)->count())->toBe(1);
    expect(\App\Models\UsuarioEndereco::where('usuario_id', $cliente->id)->count())->toBe(1);
    expect($cliente->fresh()->dados->whatsapp)->toBe('99999-0000');
    expect($cliente->fresh()->endereco->logradouro)->toBe('Rua Nova');
});

// ---------------------------------------------------------------------------
// PUT /api/perfis/senhas — troca de senha logada (Fatia C / D4)
// ---------------------------------------------------------------------------

it('alterar senha exige autenticacao', function () {
    $this->putJson('/api/perfis/senhas')->assertUnauthorized();
});

it('alterar senha troca quando senha atual correta', function () {
    $cliente = actingAsCliente(createCliente(['senha' => 'senhaatual1']));

    $this->putJson('/api/perfis/senhas', [
        'senha_atual' => 'senhaatual1',
        'senha' => 'novasenha123',
        'senha_confirmation' => 'novasenha123',
    ])->assertOk();

    expect(\Illuminate\Support\Facades\Hash::check('novasenha123', $cliente->fresh()->senha))->toBeTrue();
});

it('alterar senha rejeita senha atual incorreta', function () {
    $cliente = actingAsCliente(createCliente(['senha' => 'senhaatual1']));
    $original = $cliente->fresh()->senha;

    $this->putJson('/api/perfis/senhas', [
        'senha_atual' => 'errada000',
        'senha' => 'novasenha123',
        'senha_confirmation' => 'novasenha123',
    ])->assertStatus(422)->assertJsonValidationErrors(['senha_atual']);

    expect($cliente->fresh()->senha)->toBe($original);
});

it('alterar senha rejeita confirmacao divergente', function () {
    actingAsCliente(createCliente(['senha' => 'senhaatual1']));

    $this->putJson('/api/perfis/senhas', [
        'senha_atual' => 'senhaatual1',
        'senha' => 'novasenha123',
        'senha_confirmation' => 'outracoisa9',
    ])->assertStatus(422)->assertJsonValidationErrors(['senha']);
});

it('alterar senha exige a senha atual', function () {
    actingAsCliente(createCliente(['senha' => 'senhaatual1']));

    $this->putJson('/api/perfis/senhas', [
        'senha' => 'novasenha123',
        'senha_confirmation' => 'novasenha123',
    ])->assertStatus(422)->assertJsonValidationErrors(['senha_atual']);
});

it('alterar senha rejeita nova curta', function () {
    actingAsCliente(createCliente(['senha' => 'senhaatual1']));

    $this->putJson('/api/perfis/senhas', [
        'senha_atual' => 'senhaatual1',
        'senha' => 'curta',
        'senha_confirmation' => 'curta',
    ])->assertStatus(422)->assertJsonValidationErrors(['senha']);
});
