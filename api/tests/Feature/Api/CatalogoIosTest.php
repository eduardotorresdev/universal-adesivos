<?php

use App\Models\Carrinho;
use App\Models\CarrinhoItem;
use App\Models\Pedido;
use App\Models\Produto;
use Illuminate\Support\Facades\Mail;

// Produto com `oculto_ios` não existe para o app do iPhone; no Android e no navegador aparece.

const UA_IOS = 'UniversalAdesivos/10 CFNetwork/3860.600.12 Darwin/25.5.0';
const UA_ANDROID = 'okhttp/4.12.0';
const UA_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Mobile/15E148 Safari/604.1';

/** Um produto visível e um escondido (título inventado), cada um no seu tipo, ambos com foto. */
function doisProdutos(float $precoOculto = 100.0): array
{
    $visivel = makeCatalogProduct(['title' => 'Faixa lisa', 'categoria_slug' => 'faixas', 'foto' => true]);
    $oculto = makeCatalogProduct([
        'title' => 'Adesivo do mascote', 'categoria_slug' => 'mascotes', 'categoria_title' => 'Mascotes', 'foto' => true,
        'quantidades' => [['prev_price' => null, 'price' => $precoOculto, 'quantidade' => 1]],
    ]);
    $oculto['produto']->update(['oculto_ios' => true]);

    return [$visivel, $oculto];
}

it('some das listas, busca, detalhe e categorias só no app do iPhone', function () {
    [$visivel, $oculto] = doisProdutos();
    [$v, $o] = [$visivel['produto']->id, $oculto['produto']->id];
    $cat = $oculto['categoria']->id;

    foreach ([UA_IOS => false, UA_ANDROID => true, UA_SAFARI => true] as $ua => $aparece) {
        $this->withHeader('User-Agent', $ua);

        $lista = $this->getJson('/api/produtos')->assertOk();
        expect(in_array($o, $lista->json('data.*.id'), true))->toBe($aparece)
            ->and($lista->json('meta.total'))->toBe($aparece ? 2 : 1)
            ->and($this->getJson('/api/produtos?search=mascote')->json('meta.total'))->toBe($aparece ? 1 : 0)
            ->and($this->getJson("/api/categorias/{$cat}/produtos")->json('meta.total'))->toBe($aparece ? 1 : 0)
            ->and($this->getJson('/api/categorias/contagens')->json('data.total'))->toBe($aparece ? 2 : 1);
        $this->getJson("/api/produtos/{$o}")->assertStatus($aparece ? 200 : 404);
        $this->getJson("/api/produtos/{$v}")->assertOk()->assertJsonMissingPath('data.oculto_ios');

        foreach (['arvores', 'facetas', 'barras'] as $rota) {
            $json = $this->getJson("/api/categorias/{$rota}")->assertOk()->getContent();
            if (! $aparece) {
                expect($json)->not->toContain('mascotes');
            }
        }
    }
});

it('categoria sem produto visível no iPhone não aparece nem para o membro do segmento', function () {
    [, $oculto] = doisProdutos();
    $membro = actingAsCliente();
    $segmento = createSegmento();
    $segmento->clientes()->attach($membro->id);
    $segmento->produtos()->attach($oculto['produto']->id, ['origem' => 'manual']);

    foreach (['arvores', 'facetas'] as $rota) {
        expect($this->withHeader('User-Agent', UA_ANDROID)->getJson("/api/categorias/{$rota}")->getContent())->toContain('mascotes')
            ->and($this->withHeader('User-Agent', UA_IOS)->getJson("/api/categorias/{$rota}")->getContent())->not->toContain('mascotes');
    }
});

it('some de favoritos, recomendações e brindes no iPhone', function () {
    [$visivel, $oculto] = doisProdutos();
    $o = $oculto['produto']->id;
    actingAsCliente();
    $this->postJson('/api/favoritos', ['produto_id' => $o])->assertCreated();
    createRecomendacao(['gatilho_tipo' => 'global', 'produto_recomendado_id' => $o]);
    // Outro produto: o que o carrinho ganha de brinde não é recomendado.
    $brinde = makeCatalogProduct(['title' => 'Chaveiro do mascote'])['produto'];
    $brinde->update(['oculto_ios' => true]);
    createBrinde(['brinde_produto_id' => $brinde->id, 'condicao_valor' => 1]);
    addItemAoCarrinho($visivel['produto'], $visivel['quantidades']->first(), 1);
    $payload = ['produtos' => [['id' => $visivel['produto']->id]]];

    $this->withHeader('User-Agent', UA_IOS);
    expect($this->getJson('/api/favoritos')->json('data'))->toBe([])
        ->and($this->postJson('/api/carrinhos/recomendacoes', $payload)->json('recomendacoes'))->toBe([])
        ->and($this->getJson('/api/carrinhos')->json('brinde'))->toBeNull();
    $this->postJson('/api/favoritos', ['produto_id' => $o])->assertNotFound();

    $this->withHeader('User-Agent', UA_ANDROID);
    expect($this->getJson('/api/favoritos')->json('data.*.id'))->toBe([$o])
        ->and($this->postJson('/api/carrinhos/recomendacoes', $payload)->json('recomendacoes.0.produto.id'))->toBe($o)
        ->and($this->getJson('/api/carrinhos')->json('brinde'))->not->toBeNull();
});

it('no iPhone o carrinho soma só o visível e nada é apagado, nem o cupom', function () {
    [$visivel, $oculto] = doisProdutos();
    actingAsCliente();
    addItemAoCarrinho($visivel['produto'], $visivel['quantidades']->first(), 2); // 25
    addItemAoCarrinho($oculto['produto'], $oculto['quantidades']->first(), 1); // 100
    createCupom(['codigo' => 'MINIMO', 'valor_minimo' => 100]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'MINIMO'])->assertOk();

    $this->withHeader('User-Agent', UA_IOS);
    $this->getJson('/api/carrinhos')->assertJsonCount(1, 'itens')->assertJsonPath('totais.subtotal', 25)->assertJsonPath('cupom', null);
    // Escrita (poda de produto morto) e "limpar" também não levam o escondido.
    $this->patchJson("/api/carrinhos/itens/{$visivel['produto']->id}", ['quantidade' => 3])->assertOk();
    $this->deleteJson('/api/carrinhos/itens')->assertOk()->assertJsonCount(0, 'itens');

    $this->withHeader('User-Agent', UA_ANDROID);
    $this->getJson('/api/carrinhos')->assertJsonCount(1, 'itens')->assertJsonPath('cupom.codigo', 'MINIMO');
});

it('fechar o pedido no iPhone leva só o visível e o resto continua no carrinho', function () {
    Mail::fake();
    [$visivel, $oculto] = doisProdutos();
    $cliente = actingAsCliente();
    addItemAoCarrinho($visivel['produto'], $visivel['quantidades']->first(), 2);
    addItemAoCarrinho($oculto['produto'], $oculto['quantidades']->first(), 1);
    createCupom(['codigo' => 'MINIMO', 'valor_minimo' => 100]);
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'MINIMO'])->assertOk();

    $this->withHeader('User-Agent', UA_IOS)
        ->postJson('/api/pedidos', ['produtos' => [cartPayload($visivel['produto'], $visivel['quantidades']->first())]])
        ->assertSuccessful();

    expect(Pedido::latest('id')->first()->Produtos()->count())->toBe(1);
    $aberto = Carrinho::where('usuario_id', $cliente->id)->where('status', 'aberto')->sole();
    expect($aberto->Itens()->pluck('produto_id')->all())->toBe([$oculto['produto']->id])
        ->and($aberto->cupom_codigo)->toBe('MINIMO')
        ->and(CarrinhoItem::count())->toBe(2);
});

it('com item escondido, cupom que deixou de valer barra o pedido e sai do carrinho', function () {
    Mail::fake();
    [$visivel, $oculto] = doisProdutos();
    actingAsCliente();
    addItemAoCarrinho($visivel['produto'], $visivel['quantidades']->first(), 2);
    addItemAoCarrinho($oculto['produto'], $oculto['quantidades']->first(), 1);
    $cupom = createCupom();
    $this->postJson('/api/carrinhos/cupons', ['codigo' => 'MOTO10'])->assertOk();

    $this->withHeader('User-Agent', UA_IOS);
    $this->getJson('/api/carrinhos')->assertJsonPath('totais.total', 22.5);
    $cupom->update(['ativo' => false]);

    $this->postJson('/api/pedidos', ['produtos' => [cartPayload($visivel['produto'], $visivel['quantidades']->first())]])
        ->assertStatus(422)->assertJsonPath('code', 'CUPOM_INATIVO');
    expect(Pedido::count())->toBe(0);
    $this->getJson('/api/carrinhos')->assertJsonPath('cupom', null);
    expect(Carrinho::sole()->cupom_codigo)->toBeNull();
});

it('pedido antigo continua no histórico do iPhone, sem a foto do produto escondido', function () {
    Mail::fake();
    [, $oculto] = doisProdutos();
    actingAsCliente();
    $this->postJson('/api/pedidos', ['produtos' => [cartPayload($oculto['produto'], $oculto['quantidades']->first())]])->assertSuccessful();
    $pedido = Pedido::latest('id')->first();

    $this->withHeader('User-Agent', UA_IOS);
    $this->getJson('/api/pedidos')->assertJsonPath('data.0.produtos.0.title', 'Adesivo do mascote')->assertJsonPath('data.0.produtos.0.fotos', null);
    $this->getJson("/api/pedidos/{$pedido->id}")->assertJsonPath('data.produtos.0.fotos', null);

    $this->withHeader('User-Agent', UA_ANDROID);
    expect($this->getJson('/api/pedidos')->json('data.0.produtos.0.fotos'))->not->toBeNull();
});

it('o comando marca pelo arquivo, simula, desfaz e recusa o que não é id', function () {
    $a = makeCatalogProduct()['produto'];
    $arquivo = tempnam(sys_get_temp_dir(), 'ids');
    file_put_contents($arquivo, "{$a->id}\n999999\n");

    $this->artisan('produtos:ocultar-ios', ['arquivo' => $arquivo, '--simular' => true])->expectsOutput('Mudariam: 1')->assertSuccessful();
    expect($a->fresh()->oculto_ios)->toBeFalse();
    $this->artisan('produtos:ocultar-ios', ['arquivo' => $arquivo])->expectsOutput('Mudados: 1')->assertSuccessful();
    expect($a->fresh()->oculto_ios)->toBeTrue();
    $this->artisan('produtos:ocultar-ios', ['arquivo' => $arquivo, '--mostrar' => true])->assertSuccessful();
    expect($a->fresh()->oculto_ios)->toBeFalse();

    file_put_contents($arquivo, "id;titulo\n{$a->id};x\n");
    $this->artisan('produtos:ocultar-ios', ['arquivo' => $arquivo])->assertFailed();
    unlink($arquivo);
});

it('o CMS grava e devolve a marcação', function () {
    $c = makeCatalogProduct(['foto' => true]);
    actingAsAdmin();
    $corpo = [
        'title' => 'Novo', 'status_id' => 1, 'categoria_id' => $c['categoria']->id, 'oculto_ios' => true,
        'fotos' => [['id' => $c['foto']->id]],
        'quantidades' => [['quantidade_tipo_id' => $c['tipo']->id, 'quantidade' => 1, 'price' => '10,00']],
    ];
    $id = $this->postJson('/api/produtos', $corpo + ['description' => null])->assertOk()->json('id');

    expect(Produto::find($id)->oculto_ios)->toBeTrue();
    $this->getJson("/api/produtos/cadastros/{$id}")->assertJsonPath('oculto_ios', true);
});

it('os documentos legais não levam à loja', function (string $rota) {
    $html = $this->withoutVite()->get($rota)->assertOk()->getContent();

    expect($html)->not->toContain('href="'.url('/').'"')
        ->not->toContain('href="'.route('atendimento').'"')
        ->not->toContain('href="'.route('area-do-cliente').'"')
        ->not->toContain('header__busca')
        ->toContain('id="contato"')
        ->toContain('href="'.route('privacidade'));
})->with(['/privacidade', '/termos', '/exclusao-de-conta']);
