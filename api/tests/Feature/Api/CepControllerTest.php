<?php

use App\Models\Cidade;
use App\Models\Estado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
});

it('returns 422 for an invalid CEP format', function () {
    $this->getJson('/api/ceps/abc/endereco')->assertStatus(422);
    $this->getJson('/api/ceps/1234567/endereco')->assertStatus(422);
});

it('returns a cached address without making an HTTP call', function () {
    Http::fake();

    $payload = ['logradouro' => 'Av Paulista', 'uf' => 'SP', 'localidade' => 'São Paulo', 'estado_id' => 1, 'cidade_id' => 1];
    Cache::put('cep[01310-100]', json_encode($payload), now()->addMonth());

    $this->getJson('/api/ceps/01310-100/endereco')
        ->assertOk()
        ->assertJsonPath('logradouro', 'Av Paulista');

    Http::assertNothingSent();
});

it('queries viacep and resolves estado_id and cidade_id from the database', function () {
    $estado = Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);
    $cidade = Cidade::create(['nome' => 'Fortaleza', 'estado_id' => $estado->id]);

    Http::fake([
        'viacep.com.br/*' => Http::response([
            'cep' => '60000-000',
            'logradouro' => 'Rua Teste',
            'bairro' => 'Centro',
            'localidade' => 'Fortaleza',
            'uf' => 'CE',
        ], 200),
    ]);

    $this->getJson('/api/ceps/60000-000/endereco')
        ->assertOk()
        ->assertJsonPath('estado_id', $estado->id)
        ->assertJsonPath('cidade_id', $cidade->id)
        ->assertJsonPath('localidade', 'Fortaleza');
});

it('caches the viacep result after the first lookup', function () {
    $estado = Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);
    $cidade = Cidade::create(['nome' => 'Fortaleza', 'estado_id' => $estado->id]);

    Http::fake([
        'viacep.com.br/*' => Http::response([
            'cep' => '60000-000',
            'logradouro' => 'Rua Teste',
            'bairro' => 'Centro',
            'localidade' => 'Fortaleza',
            'uf' => 'CE',
        ], 200),
    ]);

    $this->getJson('/api/ceps/60000-000/endereco')->assertOk();

    Http::assertSentCount(1);

    // Second call should use cache
    $this->getJson('/api/ceps/60000-000/endereco')->assertOk();

    Http::assertSentCount(1);
});

it('returns 404 "CEP não encontrado" when viacep answers {"erro": true}', function () {
    Http::fake(['viacep.com.br/*' => Http::response(['erro' => true], 200)]);

    $this->getJson('/api/ceps/99999-999/endereco')
        ->assertNotFound()
        ->assertJsonPath('message', 'CEP não encontrado');

    expect(Cache::has('cep[99999-999]'))->toBeFalse();
});

it('returns 503 when viacep is down or times out', function () {
    Http::fake(['viacep.com.br/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);

    $this->getJson('/api/ceps/60000-000/endereco')->assertStatus(503);

    Http::fake(['viacep.com.br/*' => Http::response('Bad Gateway', 502)]);

    $this->getJson('/api/ceps/60000-000/endereco')->assertStatus(503);

    expect(Cache::has('cep[60000-000]'))->toBeFalse();
});

it('resolves the cidade by name and estado (homonymous cities in other UFs)', function () {
    $pi = Estado::create(['uf' => 'PI', 'nome' => 'Piauí']);
    $rs = Estado::create(['uf' => 'RS', 'nome' => 'Rio Grande do Sul']);
    Cidade::create(['nome' => 'Bom Jesus', 'estado_id' => $pi->id]);
    $bomJesusRs = Cidade::create(['nome' => 'Bom Jesus', 'estado_id' => $rs->id]);

    Http::fake(['viacep.com.br/*' => Http::response([
        'cep' => '95290-000', 'logradouro' => '', 'bairro' => '', 'localidade' => 'Bom Jesus', 'uf' => 'RS',
    ], 200)]);

    $this->getJson('/api/ceps/95290-000/endereco')
        ->assertOk()
        ->assertJsonPath('estado_id', $rs->id)
        ->assertJsonPath('cidade_id', $bomJesusRs->id);
});

it('returns null ids instead of 500 when the cidade is not in the database', function () {
    $estado = Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);

    Http::fake(['viacep.com.br/*' => Http::response([
        'cep' => '60000-000', 'logradouro' => 'Rua Teste', 'bairro' => 'Centro', 'localidade' => 'Inexistente', 'uf' => 'CE',
    ], 200)]);

    $this->getJson('/api/ceps/60000-000/endereco')
        ->assertOk()
        ->assertJsonPath('estado_id', $estado->id)
        ->assertJsonPath('cidade_id', null);
});

it('returns 404 when viacep does not know the CEP', function () {
    Http::fake(['viacep.com.br/*' => Http::response(['erro' => true], 200)]);

    $this->getJson('/api/ceps/99999-999/endereco')
        ->assertNotFound()
        ->assertJsonPath('message', 'CEP não encontrado.');

    expect(Cache::has('cep[99999-999]'))->toBeFalse();
});

it('returns 503 when viacep is unreachable', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

    $this->getJson('/api/ceps/60000-000/endereco')->assertStatus(503);
});

it('resolves the cidade within the estado and leaves ids null when not found', function () {
    $pi = Estado::create(['uf' => 'PI', 'nome' => 'Piauí']);
    $ba = Estado::create(['uf' => 'BA', 'nome' => 'Bahia']);
    Cidade::create(['nome' => 'Bom Jesus', 'estado_id' => $pi->id]);
    $bomJesusBa = Cidade::create(['nome' => 'Bom Jesus', 'estado_id' => $ba->id]);

    Http::fake([
        'viacep.com.br/ws/47600000/*' => Http::response(['localidade' => 'Bom Jesus', 'uf' => 'BA'], 200),
        'viacep.com.br/ws/69900000/*' => Http::response(['localidade' => 'Rio Branco', 'uf' => 'AC'], 200),
    ]);

    $this->getJson('/api/ceps/47600000/endereco')->assertOk()->assertJsonPath('cidade_id', $bomJesusBa->id);
    $this->getJson('/api/ceps/69900000/endereco')->assertOk()
        ->assertJsonPath('estado_id', null)->assertJsonPath('cidade_id', null);
});
