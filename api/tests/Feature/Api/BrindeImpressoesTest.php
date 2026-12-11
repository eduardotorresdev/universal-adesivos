<?php

use App\Models\Carrinho;

it('impressoes grava evento vista', function () {
    $brinde = createBrinde();

    $this->postJson('/api/carrinhos/brindes/impressoes', [
        'brinde_id' => $brinde->id,
        'device_id' => 'guest-vista-1',
    ])->assertNoContent();

    $this->assertDatabaseHas('brinde_eventos', [
        'tipo' => 'vista',
        'brinde_id' => $brinde->id,
        'produto_brinde_id' => $brinde->brinde_produto_id,
        'usuario_id' => null,
        'device_id' => 'guest-vista-1',
    ]);
});

it('impressoes rejeita brinde inexistente', function () {
    $this->postJson('/api/carrinhos/brindes/impressoes', [
        'brinde_id' => 999999,
    ])->assertUnprocessable();

    $this->assertDatabaseCount('brinde_eventos', 0);
});

it('impressoes de logado resolve usuario e carrinho', function () {
    $cliente = actingAsCliente();
    $carrinho = Carrinho::resolverAbertoPara($cliente->id);
    $brinde = createBrinde();

    $this->postJson('/api/carrinhos/brindes/impressoes', [
        'brinde_id' => $brinde->id,
    ])->assertNoContent();

    $this->assertDatabaseHas('brinde_eventos', [
        'tipo' => 'vista',
        'brinde_id' => $brinde->id,
        'usuario_id' => $cliente->id,
        'carrinho_id' => $carrinho->id,
    ]);
});
