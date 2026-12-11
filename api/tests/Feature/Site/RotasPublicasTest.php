<?php

// A rota de debug /pdf-test expunha o PDF de um pedido real (dados do cliente) e, por
// reusar o nome `home`, sequestrava `route('home')` (ex.: redirect do logout).
it('não expõe /pdf-test', function () {
    $this->get('/pdf-test')->assertNotFound();
});

it('route home aponta para a vitrine', function () {
    expect(route('home'))->toBe(url('/'));
});
