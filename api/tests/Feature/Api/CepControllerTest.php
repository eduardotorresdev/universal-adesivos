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
