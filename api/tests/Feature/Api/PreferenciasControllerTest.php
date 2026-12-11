<?php

use App\Models\Consentimento;
use App\Models\Preferencia;

it('stores guest preferences by dispositivo_id without a consentimento', function () {
    createTipo('capas');
    createTipo('adesivos');

    $this->postJson('/api/preferencias', [
        'dispositivo_id' => 'dev-1',
        'interesses' => ['capas', 'adesivos', 'capas'],
        'optin_whatsapp' => true,
        'origem' => 'onboarding',
    ])->assertCreated()->assertJsonPath('data.usuario_id', null);

    $row = Preferencia::sole();
    expect($row->dispositivo_id)->toBe('dev-1');
    expect($row->interesses)->toBe(['capas', 'adesivos']);
    expect($row->categoria_ids)->toBe([]);
    expect($row->optin_whatsapp)->toBeTrue();
    expect(Consentimento::count())->toBe(0);
});

it('rejects interesses outside the tipo_produto filter', function () {
    createTipo('capas');
    createOpcao(createFiltro('cor', 'Cor'), 'vermelho', 'Vermelho');

    $this->postJson('/api/preferencias', [
        'dispositivo_id' => 'dev-1',
        'interesses' => ['capas', 'vermelho'],
        'optin_whatsapp' => false,
        'origem' => 'onboarding',
    ])->assertUnprocessable()->assertJsonValidationErrors(['interesses.1']);

    expect(Preferencia::count())->toBe(0);
});

it('still accepts categoria_ids from older app versions', function () {
    $this->postJson('/api/preferencias', [
        'dispositivo_id' => 'dev-1',
        'categoria_ids' => [3, 5, 3],
        'optin_whatsapp' => false,
        'origem' => 'onboarding',
    ])->assertCreated();

    $row = Preferencia::sole();
    expect($row->categoria_ids)->toBe([3, 5]);
    expect($row->interesses)->toBe([]);
});

it('stores logged-in preferences and records the whatsapp consentimento', function () {
    $cliente = actingAsCliente();

    $this->postJson('/api/preferencias', [
        'dispositivo_id' => 'dev-2',
        'interesses' => [],
        'optin_whatsapp' => true,
        'origem' => 'onboarding',
    ])->assertCreated()->assertJsonPath('data.usuario_id', $cliente->id);

    $consentimento = Consentimento::where('usuario_id', $cliente->id)->sole();
    expect($consentimento->acao)->toBe('optin');
    expect($consentimento->origem)->toBe('onboarding');
});

it('records an optout consentimento when the cliente declines', function () {
    $cliente = actingAsCliente();

    $this->postJson('/api/preferencias', [
        'interesses' => [],
        'optin_whatsapp' => false,
        'origem' => 'onboarding',
    ])->assertCreated();

    expect(Consentimento::where('usuario_id', $cliente->id)->sole()->acao)->toBe('optout');
});

it('requires dispositivo_id for guests', function () {
    $this->postJson('/api/preferencias', [
        'interesses' => [],
        'optin_whatsapp' => false,
        'origem' => 'onboarding',
    ])->assertUnprocessable()->assertJsonValidationErrors(['dispositivo_id']);

    expect(Preferencia::count())->toBe(0);
});
