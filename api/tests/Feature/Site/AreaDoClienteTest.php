<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;

/**
 * Regressão do erro de produção "Attempt to read property url on null"
 * (area-do-cliente.blade.php): itens de pedido antigos podem ter perdido a
 * foto e/ou a embalagem congelada, e a Área do Cliente não pode quebrar.
 */
it('renderiza pedido cujo item não tem foto nem embalagem', function () {
    $catalog = makeCatalogProduct();
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'entregue']);

    PedidoProduto::create([
        'title' => 'Adesivo sem foto',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 2,
        'pedido_id' => $pedido->id,
    ]);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee('Pedido #'.$pedido->id)
        ->assertSee('Adesivo sem foto')
        ->assertDontSee('produto__img', false);
});

it('mostra a foto do item quando ela existe', function () {
    $catalog = makeCatalogProduct();
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'entregue']);

    $item = PedidoProduto::create([
        'title' => 'Adesivo com foto',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 1,
        'pedido_id' => $pedido->id,
    ]);
    $foto = $item->fotos()->create(['path' => 'fotos/adesivo-com-foto.jpg', 'thumb_path' => 'fotos/thumb.jpg']);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee('produto__img', false)
        ->assertSee($foto->url, false);
});

it('preço do item sem embalagem é zero em vez de quebrar', function () {
    $catalog = makeCatalogProduct();
    $pedido = Pedido::create([]);

    $item = PedidoProduto::create([
        'title' => 'Sem embalagem',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 3,
        'pedido_id' => $pedido->id,
    ]);

    expect($item->price)->toEqual(0);
});

it('linha brinde mostra selo Brinde e Grátis no lugar de R$ 0,00', function () {
    $catalog = makeCatalogProduct();
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'entregue']);

    PedidoProduto::create([
        'title' => 'Grampo 8/6',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 1,
        'pedido_id' => $pedido->id,
        'brinde' => true,
    ]);

    $this->actingAs($cliente)
        ->withoutVite()
        ->get('/area-do-cliente')
        ->assertOk()
        ->assertSee('Grampo 8/6')
        ->assertSee('Brinde')
        ->assertSee('Grátis');
});
