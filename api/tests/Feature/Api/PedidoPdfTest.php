<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Usuario;

function pedidoComItem(array $pedidoAttrs = [], bool $comEmbalagem = true): Pedido
{
    $catalog = makeCatalogProduct();
    $pedido = Pedido::create(array_merge(['status' => 'confirmado', 'nome' => 'Visitante', 'telefone' => '(99) 99999-0000'], $pedidoAttrs));
    $item = PedidoProduto::create([
        'title' => 'Adesivo',
        'categoria_id' => $catalog['categoria']->id,
        'quantidade' => 2,
        'pedido_id' => $pedido->id,
    ]);
    if ($comEmbalagem) {
        $item->quantidades()->create([
            'prev_price' => null,
            'price' => 10.0,
            'quantidade_tipo_id' => $catalog['tipo']->id,
            'quantidade' => 1,
            'produto_id' => $item->id,
        ]);
    }

    return $pedido->fresh();
}

it('gera o pdf real de pedido de visitante', function () {
    actingAsAdmin();
    $pedido = pedidoComItem();

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk();
});

it('gera o pdf real de pedido de cliente completo', function () {
    actingAsAdmin();
    $cliente = createCliente();
    $pedido = pedidoComItem(['usuario_id' => $cliente->id]);

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk();
});

it('gera o pdf de cliente sem dados nem endereço', function () {
    actingAsAdmin();
    $cliente = Usuario::create(['tipo_id' => 2, 'status_id' => 1, 'nome' => 'Só Telefone', 'email' => null, 'senha' => 'x']);
    $pedido = pedidoComItem(['usuario_id' => $cliente->id]);

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk();
});

it('gera o pdf com item sem embalagem', function () {
    actingAsAdmin();
    $pedido = pedidoComItem([], false);

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk();
});

it('mostra no pdf os dados que o cliente tem e omite os que faltam', function () {
    $cliente = Usuario::create(['tipo_id' => 2, 'status_id' => 1, 'nome' => 'Só Telefone', 'email' => null, 'senha' => 'x']);
    $pedido = pedidoComItem(['usuario_id' => $cliente->id]);

    $html = view('pdfs.pedido', ['pedido' => $pedido])->render();

    expect($html)->toContain('Só Telefone')
        ->not->toContain('CPF/CNPJ')
        ->not->toContain('Logradouro');
});

it('rota web antiga do pdf não serve mais o pdf: cai no shell do CMS, para cliente e visitante', function () {
    $this->withoutVite();
    $pedido = pedidoComItem(['usuario_id' => createCliente(['nome' => 'Fulano Sigiloso'])->id]);

    foreach ([null, createCliente(), Usuario::find($pedido->usuario_id)] as $user) {
        $user ? actingAsCliente($user) : null;
        $r = $this->get("/admin/pedidos/pdf/{$pedido->id}");
        expect($r->headers->get('content-type'))->not->toContain('pdf');
        expect($r->getContent())->not->toContain('Fulano Sigiloso');
    }
});

it('admin baixa o pdf pela api', function () {
    $pedido = pedidoComItem();
    actingAsAdmin();

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('cliente não baixa pdf de pedido pela api', function () {
    $pedido = pedidoComItem(['usuario_id' => createCliente()->id]);
    actingAsCliente();

    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertForbidden();
});
