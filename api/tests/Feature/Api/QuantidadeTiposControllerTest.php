<?php

use App\Models\QuantidadeTipo;

it('requires auth', function () {
    $this->getJson('/api/quantidade-tipos')->assertUnauthorized();
});

it('returns all quantidade tipos', function () {
    QuantidadeTipo::create([
        'title' => 'Unidade',
        'template' => '1 unidade',
        'template_plural' => '{n} unidades',
        'slug' => 'unidade',
    ]);

    actingAsAdmin();

    $this->getJson('/api/quantidade-tipos')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonFragment(['slug' => 'unidade']);
});

it('includes all expected fields in the response', function () {
    $tipo = QuantidadeTipo::create([
        'title' => 'Caixa',
        'template' => '1 caixa',
        'template_plural' => '{n} caixas',
        'slug' => 'caixa',
    ]);

    actingAsAdmin();

    $this->getJson('/api/quantidade-tipos')
        ->assertOk()
        ->assertJsonFragment([
            'id' => $tipo->id,
            'title' => 'Caixa',
            'template' => '1 caixa',
            'template_plural' => '{n} caixas',
            'slug' => 'caixa',
        ]);
});
