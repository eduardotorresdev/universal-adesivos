<?php

it('renders stale cart bindings on the checkout page', function () {
    $this->withoutVite();

    $this->get('/minha-compra')
        ->assertOk()
        ->assertSee('compra__item--desatualizado', false)
        ->assertSee('produto__desatualizado', false)
        ->assertSee('Pacote indisponível', false);
});

it('renders stale cart bindings on the cart component', function () {
    $this->withoutVite();

    $html = view('components.carrinho', ['className' => 'teste'])->render();

    expect($html)->toContain('produto--desatualizado')
        ->and($html)->toContain('produto__desatualizado')
        ->and($html)->toContain('Pacote indisponível');
});
