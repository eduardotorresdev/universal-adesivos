<?php

// #156: a vitrine destaca a embalagem mais econômica, com o preço por unidade e o selo.
it('vitrine do cliente: pacote econômico em destaque com "cada", total do pacote e selo', function () {
    $this->withoutVite();
    makeCatalogProduct(['title' => 'Capa Teste', 'quantidades' => [
        ['prev_price' => null, 'price' => 16, 'quantidade' => 1],
        ['prev_price' => null, 'price' => 700, 'quantidade' => 50],
    ]]);

    $this->actingAs(createCliente())->get('/')->assertOk()
        ->assertSee('R$ 14,00', false)
        ->assertSee('R$ 700,00 o pacote com 50 un.')
        ->assertSee('-12% por unidade')
        ->assertSee('ou R$ 16,00');
});

it('pacote mais caro por unidade: continua a primeira embalagem, sem selo', function () {
    $this->withoutVite();
    makeCatalogProduct(['title' => 'Capa Cara', 'quantidades' => [
        ['prev_price' => null, 'price' => 16, 'quantidade' => 1],
        ['prev_price' => null, 'price' => 900, 'quantidade' => 50],
    ]]);

    $this->actingAs(createCliente())->get('/')->assertOk()
        ->assertSee('ou R$ 900,00')
        ->assertDontSee('o pacote')
        ->assertDontSee('por unidade');
});

it('convidado: o preço antigo riscado é o do pacote, não o dividido por unidade', function () {
    $this->withoutVite();
    makeCatalogProduct(['title' => 'Capa Promo', 'quantidades' => [
        ['prev_price' => null, 'price' => 16, 'quantidade' => 1],
        ['prev_price' => 800, 'price' => 700, 'quantidade' => 50],
    ]]);

    $this->get('/')->assertOk()
        ->assertSee('R$ 800,00')
        ->assertDontSee('R$ 16,00');
});

it('botão do card com pacote: o total numa 2ª linha só para o logado', function () {
    $this->withoutVite();
    makeCatalogProduct(['title' => 'Capa Botao', 'quantidades' => [
        ['prev_price' => null, 'price' => 16, 'quantidade' => 1],
        ['prev_price' => null, 'price' => 700, 'quantidade' => 50],
    ]]);

    $this->actingAs(createCliente())->get('/')->assertOk()
        ->assertSee('<small class="produto__action-total">R$ 700,00</small>', false);
    auth()->logout();
    $this->get('/')->assertOk()->assertDontSee('produto__action-total"', false);
});
