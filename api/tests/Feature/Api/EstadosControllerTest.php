<?php

use App\Models\Estado;

it('returns all estados', function () {
    Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);
    Estado::create(['uf' => 'SP', 'nome' => 'São Paulo']);

    $this->getJson('/api/estados')
        ->assertOk()
        ->assertJsonCount(2);
});

it('returns an empty array when no estados exist', function () {
    $this->getJson('/api/estados')
        ->assertOk()
        ->assertJson([]);
});

it('includes uf and nome fields in each estado', function () {
    Estado::create(['uf' => 'CE', 'nome' => 'Ceará']);

    $response = $this->getJson('/api/estados')->assertOk();

    expect($response->json('0'))->toMatchArray(['uf' => 'CE', 'nome' => 'Ceará']);
});
