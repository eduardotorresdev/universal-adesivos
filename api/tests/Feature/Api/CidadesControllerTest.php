<?php

use App\Models\Cidade;
use App\Models\Estado;

it('returns only cidades belonging to the requested estado', function () {
    $ce = Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);
    $sp = Estado::create(['uf' => 'SP', 'nome' => 'São Paulo']);

    Cidade::create(['nome' => 'Fortaleza', 'estado_id' => $ce->id]);
    Cidade::create(['nome' => 'Caucaia', 'estado_id' => $ce->id]);
    Cidade::create(['nome' => 'São Paulo', 'estado_id' => $sp->id]);

    $this->getJson("/api/estados/{$ce->id}/cidades")
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonFragment(['nome' => 'Fortaleza'])
        ->assertJsonFragment(['nome' => 'Caucaia'])
        ->assertJsonMissing(['nome' => 'São Paulo']);
});

it('returns an empty array for an estado with no cidades', function () {
    $sp = Estado::create(['uf' => 'SP', 'nome' => 'São Paulo']);

    $this->getJson("/api/estados/{$sp->id}/cidades")
        ->assertOk()
        ->assertJson([]);
});

it('includes nome and estado_id fields in each cidade', function () {
    $ce = Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);
    Cidade::create(['nome' => 'Fortaleza', 'estado_id' => $ce->id]);

    $response = $this->getJson("/api/estados/{$ce->id}/cidades")->assertOk();

    expect($response->json('0'))->toMatchArray(['nome' => 'Fortaleza', 'estado_id' => $ce->id]);
});

it('returns an empty array for a nonexistent estado_id', function () {
    $this->getJson('/api/estados/99999/cidades')
        ->assertOk()
        ->assertJson([]);
});
