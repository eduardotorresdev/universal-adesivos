<?php

/**
 * ADR 0015 — a vitrine do site (Blade, `Site\ProdutosController`) é um caminho
 * próprio, fora da API JSON, e também precisa passar pelo scope `visivelPara`.
 */
it('hides an exclusivo product from the site home for a guest', function () {
    $this->withoutVite();

    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Adesivo Exclusivo Site']);
    $segmento->produtos()->attach($catalog['produto']->id);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('Adesivo Exclusivo Site');
});

it('shows an exclusivo product on the site home to an eligible cliente', function () {
    $this->withoutVite();

    $segmento = createSegmento();
    $catalog = makeCatalogProduct(['title' => 'Adesivo Exclusivo Site Elegivel']);
    $segmento->produtos()->attach($catalog['produto']->id);

    $cliente = createCliente();
    $segmento->clientes()->attach($cliente->id);

    $this->actingAs($cliente)
        ->get('/')
        ->assertOk()
        ->assertSee('Adesivo Exclusivo Site Elegivel');
});

it('hides from the site home carousel a categoria whose products are all exclusivo', function () {
    $this->withoutVite();

    $exclusiva = makeCatalogProduct(['categoria_title' => 'Adesivos Secretos', 'categoria_slug' => 'adesivos-secretos']);
    makeCatalogProduct(['categoria_title' => 'Capas Abertas', 'categoria_slug' => 'capas-abertas']);
    createSegmento()->produtos()->attach($exclusiva['produto']->id);

    $this->get('/')->assertOk()
        ->assertSee('Capas Abertas')
        ->assertDontSee('Adesivos Secretos');
});
