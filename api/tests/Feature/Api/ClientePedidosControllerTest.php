<?php

use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\QuantidadeTipo;

it('requires auth on client order routes', function () {
    $this->getJson('/api/pedidos')->assertUnauthorized();
    $this->getJson('/api/pedidos/1')->assertUnauthorized();
});

it('lists only the authenticated cliente pedidos ordered newest first', function () {
    $cliente = actingAsCliente();
    $other = createCliente();

    Pedido::create(['usuario_id' => $cliente->id]);
    Pedido::create(['usuario_id' => $cliente->id]);
    Pedido::create(['usuario_id' => $other->id]);

    $response = $this->getJson('/api/pedidos')
        ->assertOk()
        ->assertJsonPath('data.0.usuario_id', $cliente->id);

    expect(count($response->json('data')))->toBe(2);
});

it('pedidos_index_inclui_produtos_com_fotos_para_o_dono', function () {
    $cliente = actingAsCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id]);
    $item = PedidoProduto::create([
        'pedido_id' => $pedido->id,
        'original_id' => 1,
        'title' => 'Produto X',
        'categoria_id' => 1,
        'quantidade' => 1,
    ]);
    $item->Fotos()->create(['path' => 'fotos/produto-x.jpg']);
    $tipo = QuantidadeTipo::create(['title' => 'Un', 'template' => '1 un', 'template_plural' => '{n} un', 'slug' => uniqid('un-')]);
    $item->Quantidades()->create(['price' => 10.0, 'quantidade' => 1, 'quantidade_tipo_id' => $tipo->id]);

    $this->getJson('/api/pedidos')
        ->assertOk()
        ->assertJsonPath('data.0.produtos.0.id', $item->id)
        ->assertJsonPath('data.0.produtos.0.fotos.path', 'fotos/produto-x.jpg');
});

it('pedidos_index_traz_status_status_label_e_status_eventos', function () {
    $cliente = actingAsCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id, 'status' => 'confirmado']);
    $pedido->registrarNascimento();

    $this->getJson('/api/pedidos')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [[
                'status',
                'status_label',
                'status_class',
                'status_eventos',
                'economia',
            ]],
        ])
        ->assertJsonPath('data.0.status', 'confirmado')
        ->assertJsonPath('data.0.status_label', 'Confirmado');
});

it('shows a single pedido belonging to the authenticated cliente', function () {
    $cliente = actingAsCliente();

    $pedido = Pedido::create(['usuario_id' => $cliente->id]);

    $this->getJson("/api/pedidos/{$pedido->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $pedido->id);
});

it('returns 404 when pedido belongs to another cliente', function () {
    $other = createCliente();
    $pedido = Pedido::create(['usuario_id' => $other->id]);

    actingAsCliente();

    $this->getJson("/api/pedidos/{$pedido->id}")->assertNotFound();
});

it('returns 404 for unknown pedido id', function () {
    actingAsCliente();

    $this->getJson('/api/pedidos/99999')->assertNotFound();
});

it('lets an admin view any cliente pedido (dono OU admin)', function () {
    $cliente = createCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id]);

    actingAsAdmin();

    $this->getJson("/api/pedidos/{$pedido->id}")
        ->assertOk()
        ->assertJsonPath('id', $pedido->id);
});

it('nao_expoe_codigo_interno_dos_itens_ao_cliente', function () {
    $cliente = actingAsCliente();
    $pedido = Pedido::create(['usuario_id' => $cliente->id]);
    PedidoProduto::create(['pedido_id' => $pedido->id, 'original_id' => 1, 'title' => 'X', 'categoria_id' => 1, 'quantidade' => 1, 'codigo' => '1000']);

    $this->getJson('/api/pedidos')->assertOk()->assertJsonMissingPath('data.0.produtos.0.codigo');
    $this->getJson("/api/pedidos/{$pedido->id}")->assertOk()->assertJsonMissingPath('data.produtos.0.codigo');
});
