<?php

use App\Models\Favorito;
use App\Models\Pedido;
use App\Models\PedidoProduto;
use App\Models\Produto;
use Illuminate\Support\Facades\Mail;

// `codigo` é interno: só o admin o vê (Produto::$hidden + makeVisible no ProdutosController).

it('previews, favoritos e brinde (carrinhos e validações) não vazam codigo', function () {
    $cliente = actingAsCliente();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    Favorito::create(['usuario_id' => $cliente->id, 'produto_id' => $catalog['produto']->id]);
    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    Produto::whereKey($catalog['produto']->id)->update(['codigo' => 'K-SECRETO']);
    Produto::whereKey($brindeProduto->id)->update(['codigo' => 'K-BRINDE']);
    createBrinde(['condicao_valor' => 250, 'brinde_produto_id' => $brindeProduto->id]);
    addItemAoCarrinho($catalog['produto'], $catalog['quantidades']->first(), 3);

    $respostas = [
        $this->getJson('/api/categorias/contagens')->assertOk(),
        $this->getJson('/api/favoritos')->assertOk(),
        $this->getJson('/api/carrinhos')->assertOk(),
        $this->postJson('/api/carrinhos/validacoes', ['produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]])->assertOk(),
    ];
    foreach ($respostas as $r) {
        expect($r->getContent())->not->toContain('K-SECRETO')->not->toContain('K-BRINDE');
    }
    expect($respostas[2]->json('brinde.produto.id'))->toBe($brindeProduto->id)
        ->and($respostas[3]->json('brinde.produto.id'))->toBe($brindeProduto->id);
});

it('o admin continua vendo codigo em produtos/table e produtos/cadastros/{id}', function () {
    $produto = makeCatalogProduct()['produto'];
    Produto::whereKey($produto->id)->update(['codigo' => 'K-ADMIN']);
    actingAsAdmin();

    expect($this->getJson('/api/produtos/table?offset=0&limit=10&search=&orderColumn=title&orderDir=asc')->assertOk()->getContent())->toContain('K-ADMIN');
    $this->getJson("/api/produtos/cadastros/{$produto->id}")->assertOk()->assertJsonPath('codigo', 'K-ADMIN');
});

it('vitrine, pedidos do cliente e checkout com brinde não vazam codigo', function () {
    Mail::fake();
    createAdminRecipient();
    $catalog = makeCatalogProduct(['quantidades' => [['prev_price' => null, 'price' => 100.0, 'quantidade' => 1]]]);
    $brindeProduto = makeCatalogProduct(['title' => 'Chaveiro'])['produto'];
    Produto::whereKey($catalog['produto']->id)->update(['codigo' => 'K-SECRETO']);
    Produto::whereKey($brindeProduto->id)->update(['codigo' => 'K-BRINDE']);
    createBrinde(['condicao_valor' => 250, 'brinde_produto_id' => $brindeProduto->id, 'publico' => 'convidado']);
    $payload = ['nome' => 'Convidado', 'telefone' => '11987654321', 'produtos' => [cartPayload($catalog['produto'], $catalog['quantidades']->first(), ['quantidade' => 3])]];

    $checkout = $this->postJson('/api/pedidos', $payload)->assertOk();
    expect($checkout->json('brinde'))->not->toBeNull();

    $respostas = [
        $checkout,
        $this->getJson('/api/produtos')->assertOk(),
        $this->getJson("/api/produtos/{$catalog['produto']->id}")->assertOk(),
    ];
    actingAsCliente();
    $respostas[] = $this->getJson('/api/pedidos')->assertOk();
    foreach ($respostas as $r) {
        expect($r->getContent())->not->toContain('K-SECRETO')->not->toContain('K-BRINDE');
    }
});

it('o admin busca produto pelo codigo (a resposta traz só id e title) e vê a coluna Cod. no pdf do pedido', function () {
    $produto = makeCatalogProduct(['title' => 'Adesivo Busca'])['produto'];
    Produto::whereKey($produto->id)->update(['codigo' => 'K-ADMIN']);
    actingAsAdmin();

    $this->getJson('/api/produtos/busca?q=K-ADMIN')->assertOk()->assertJsonPath('data.0.id', $produto->id);

    $pedido = Pedido::create(['status' => 'confirmado', 'nome' => 'V', 'telefone' => '1']);
    PedidoProduto::create(['title' => 'Adesivo', 'codigo' => 'K-PDF', 'categoria_id' => $produto->categoria_id ?? null, 'quantidade' => 1, 'pedido_id' => $pedido->id]);
    $html = view('pdfs.pedido', ['pedido' => $pedido->fresh()])->render();
    expect($html)->toContain('Cod.')->toContain('K-PDF');
    $this->get("/api/pedidos/{$pedido->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});
