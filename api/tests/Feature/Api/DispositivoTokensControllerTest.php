<?php

use App\Models\Consentimento;
use App\Models\DeviceToken;
use App\Services\Campanha\CampanhaPublico;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;

it('inserts a new device token without auth as usuario_id null and persists plataforma', function () {
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[aaa]',
        'plataforma' => 'ios',
    ])->assertCreated()
        ->assertJsonPath('data.usuario_id', null)
        ->assertJsonPath('data.plataforma', 'ios');

    $row = DeviceToken::where('token', 'ExponentPushToken[aaa]')->sole();
    expect($row->usuario_id)->toBeNull();
    expect($row->plataforma)->toBe('ios');
});

it('upserts idempotently by token — same token twice yields a single row', function () {
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[bbb]',
        'plataforma' => 'android',
    ])->assertCreated();

    // Segundo POST do mesmo token não duplica; responde 200 (atualização).
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[bbb]',
        'plataforma' => 'android',
    ])->assertOk();

    expect(DeviceToken::where('token', 'ExponentPushToken[bbb]')->count())->toBe(1);
});

it('reassociates a pre-login token to the cliente when re-posted authenticated, without duplicating', function () {
    // Registrado antes do login (usuario_id null).
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[ccc]',
        'plataforma' => 'ios',
    ])->assertCreated()->assertJsonPath('data.usuario_id', null);

    $cliente = actingAsCliente();

    // Mesmo token, agora autenticado → ganha usuario_id, sem nova linha.
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[ccc]',
        'plataforma' => 'ios',
    ])->assertOk()->assertJsonPath('data.usuario_id', $cliente->id);

    $rows = DeviceToken::where('token', 'ExponentPushToken[ccc]')->get();
    expect($rows)->toHaveCount(1);
    expect($rows->first()->usuario_id)->toBe($cliente->id);
});

it('never regresses an associated token back to null when re-posted without auth', function () {
    $cliente = actingAsCliente();

    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[ddd]',
        'plataforma' => 'android',
    ])->assertCreated()->assertJsonPath('data.usuario_id', $cliente->id);

    // Novo POST sem sessão do mesmo token preserva a associação existente.
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[ddd]',
        'plataforma' => 'android',
    ])->assertOk()->assertJsonPath('data.usuario_id', $cliente->id);

    expect(DeviceToken::where('token', 'ExponentPushToken[ddd]')->sole()->usuario_id)->toBe($cliente->id);
});

it('rejects an unknown plataforma', function () {
    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[eee]',
        'plataforma' => 'windows',
    ])->assertStatus(422);

    expect(DeviceToken::count())->toBe(0);
});

it('requires token and plataforma', function () {
    $this->postJson('/api/dispositivos/tokens', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['token', 'plataforma']);
});

it('reconverges on a concurrent insert of the same new token via re-fetch, without duplicating or 500ing', function () {
    // Simula a corrida: um `creating` listener insere a linha vencedora (por outro
    // request concorrente) logo antes do INSERT do controller, forçando a UNIQUE a
    // estourar. O controller deve capturar, reler a linha e reaplicar a associação.
    $fired = false;
    DeviceToken::creating(function (DeviceToken $model) use (&$fired) {
        if ($fired || $model->token !== 'ExponentPushToken[race]') {
            return;
        }
        $fired = true;

        // Inserção crua (fora do Eloquent) = o "vencedor" da corrida, ainda sem usuário.
        DeviceToken::query()->getConnection()->table('device_tokens')->insert([
            'token' => 'ExponentPushToken[race]',
            'plataforma' => 'android',
            'usuario_id' => null,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);
    });

    $cliente = actingAsCliente();

    $this->postJson('/api/dispositivos/tokens', [
        'token' => 'ExponentPushToken[race]',
        'plataforma' => 'ios',
    ])->assertOk()->assertJsonPath('data.usuario_id', $cliente->id);

    $rows = DeviceToken::where('token', 'ExponentPushToken[race]')->get();
    expect($rows)->toHaveCount(1);
    // Re-fetch reaplicou a associação (não regrediu p/ null) e a plataforma do request.
    expect($rows->first()->usuario_id)->toBe($cliente->id);
    expect($rows->first()->plataforma)->toBe('ios');

    DeviceToken::flushEventListeners();
});

it('grava o aceite de ofertas do aparelho sem login e não o mexe no registro comum', function () {
    $corpo = ['token' => 'ExponentPushToken[of]', 'plataforma' => 'ios'];

    $this->postJson('/api/dispositivos/tokens', $corpo)->assertJsonPath('data.ofertas', false);
    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => true])->assertJsonPath('data.ofertas', true);
    $this->postJson('/api/dispositivos/tokens', $corpo)->assertJsonPath('data.ofertas', true);
    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => false])->assertJsonPath('data.ofertas', false);

    expect(DeviceToken::sole()->aceite_ofertas_em)->toBeNull()
        ->and(Consentimento::count())->toBe(0);
});

it('grava o consentimento de notificacoes do Cliente ao ligar e desligar', function () {
    $cliente = actingAsCliente();
    $corpo = ['token' => 'ExponentPushToken[of2]', 'plataforma' => 'android'];

    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => true])->assertJsonPath('data.ofertas', true);
    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => false])->assertJsonPath('data.ofertas', false);

    expect(Consentimento::where('usuario_id', $cliente->id)->pluck('acao')->all())->toBe(['optin', 'optout']);
});

it('não passa o aceite de uma conta para outra no mesmo aparelho', function () {
    $corpo = ['token' => 'ExponentPushToken[troca]', 'plataforma' => 'ios'];
    actingAsCliente();
    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => true])->assertJsonPath('data.ofertas', true);
    $this->postJson('/api/dispositivos/tokens', $corpo)->assertJsonPath('data.ofertas', true);

    Sanctum::actingAs(createCliente(['email' => 'outra@example.com']));
    $this->postJson('/api/dispositivos/tokens', $corpo)->assertJsonPath('data.ofertas', false);

    expect(DeviceToken::sole()->aceite_ofertas_em)->toBeNull();
});

it('mantém o aceite do visitante que depois entra na conta', function () {
    $corpo = ['token' => 'ExponentPushToken[entra]', 'plataforma' => 'ios'];
    $this->postJson('/api/dispositivos/tokens', $corpo + ['ofertas' => true])->assertJsonPath('data.ofertas', true);

    actingAsCliente();
    $this->postJson('/api/dispositivos/tokens', $corpo)->assertJsonPath('data.ofertas', true);
});

it('sem login não desfaz o opt-out da conta dona do aparelho nem reativa os outros', function () {
    $cliente = createCliente(['email' => 'saiu@example.com']);
    foreach (['x', 'y'] as $nome) {
        DeviceToken::create(['usuario_id' => $cliente->id, 'token' => "ExponentPushToken[$nome]", 'plataforma' => 'ios', 'aceite_ofertas_em' => now()]);
    }
    Consentimento::create(['usuario_id' => $cliente->id, 'canal' => 'notificacoes', 'acao' => 'optout', 'origem' => 'app']);

    $this->postJson('/api/dispositivos/tokens', ['token' => 'ExponentPushToken[x]', 'plataforma' => 'ios', 'ofertas' => true])
        ->assertJsonPath('data.ofertas', false);

    expect(Consentimento::count())->toBe(1)
        ->and(CampanhaPublico::doCliente($cliente->id)->count())->toBe(0);
});
