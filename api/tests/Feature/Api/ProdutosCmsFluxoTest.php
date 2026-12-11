<?php

use App\Models\Filtro;
use App\Models\Produto;
use App\Services\CategoriaArvoreService;

// Fluxo do CMS (Fase 3b): criar, "só clientes exclusivos", "Onde aparece", filtros nomeados e exclusão.

function filtrosDeMoto(): void
{
    $marca = createFiltro('marca_moto', 'Marca');
    createFiltro('modelo_moto', 'Modelo', $marca);
}

function corpoProduto(array $base, array $extra = []): array
{
    return array_merge([
        'title' => 'Capa Biz',
        'description' => null,
        'status_id' => 1,
        'categoria_id' => $base['categoria']->id,
        'fotos' => [['id' => createFoto()->id]],
        'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '30,00']],
    ], $extra);
}

it('fluxo do CMS: cria, vincula Onde aparece, edita e exclui', function () {
    actingAsAdmin();
    filtrosDeMoto();
    $base = makeCatalogProduct();
    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Honda', 'status_id' => 1])->assertOk()->json('data');
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'Biz', 'parent_id' => $marca['id'], 'status_id' => 1])->assertOk()->json('data');

    $id = $this->postJson('/api/produtos', corpoProduto($base))->assertOk()->json('id');
    expect($id)->toBeInt();

    $this->putJson("/api/produtos/{$id}/categorias", ['categoria_ids' => [$modelo['id']]])
        ->assertOk()->assertJsonPath('categoria_ids', [$modelo['id'], $marca['id']]);
    $this->getJson("/api/produtos/{$id}/categorias")->assertOk()
        ->assertJsonPath('categoria_id', $base['categoria']->id)->assertJsonCount(2, 'categoria_ids');

    $this->putJson("/api/produtos/{$id}", corpoProduto($base, ['title' => 'Capa Biz 125']))->assertOk();
    expect(Produto::find($id)->title)->toBe('Capa Biz 125');
    // editar o produto não mexe na classificação
    $this->getJson("/api/produtos/{$id}/categorias")->assertJsonCount(2, 'categoria_ids');

    $this->deleteJson("/api/produtos/{$id}")->assertOk();
    expect(Produto::find($id))->toBeNull();
});

it('"só clientes exclusivos": nasce inativo, recebe os segmentos e depois é ativado', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $segmento = createSegmento();

    $id = $this->postJson('/api/produtos', corpoProduto($base, ['status_id' => 2]))->assertOk()->json('id');
    $this->putJson("/api/produtos/{$id}/segmentos", ['segmento_ids' => [$segmento->id]])->assertOk();
    $this->putJson("/api/produtos/{$id}", corpoProduto($base, ['status_id' => 1]))->assertOk();

    $produto = Produto::find($id);
    expect($produto->status_id)->toBe(1)->and($produto->exclusivo)->toBeTrue();
    // visitante não enxerga
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/produtos')->assertOk()->assertJsonMissing(['id' => $id]);
});

it('tabela: filtros nomeados (ativo, exclusivo, segmento, categoria_no) e filterBy[...] funcionam juntos; devolve exclusivo', function () {
    actingAsAdmin();
    $a = makeCatalogProduct(['title' => 'Aberto ativo']);
    $b = makeCatalogProduct(['title' => 'Exclusivo ativo']);
    $c = makeCatalogProduct(['title' => 'Exclusivo inativo', 'status_id' => 2]);
    $segmento = createSegmento();
    $b['produto']->Segmentos()->sync([$segmento->id]);
    $c['produto']->Segmentos()->sync([$segmento->id]);
    $titulos = fn ($q) => collect($this->getJson("/api/produtos/table?offset=0&limit=50&orderColumn=title&orderDir=asc&{$q}")->assertOk()->json('records'))->pluck('title')->all();

    $todos = $this->getJson('/api/produtos/table?offset=0&limit=50&orderColumn=title&orderDir=asc')->assertOk()->json('records');
    expect(collect($todos)->pluck('exclusivo', 'title')->all())->toBe(['Aberto ativo' => false, 'Exclusivo ativo' => true, 'Exclusivo inativo' => true]);

    expect($titulos('exclusivo=true'))->toBe(['Exclusivo ativo', 'Exclusivo inativo'])
        ->and($titulos('exclusivo=false'))->toBe(['Aberto ativo'])
        ->and($titulos('ativo=true&exclusivo=true'))->toBe(['Exclusivo ativo'])
        ->and($titulos("segmento={$segmento->id}&ativo=false"))->toBe(['Exclusivo inativo'])
        ->and($titulos("categoria_no={$b['categoria']->id}&exclusivo=true"))->toBe(['Exclusivo ativo'])
        ->and($titulos("categoria_no={$a['categoria']->id}&exclusivo=true"))->toBe([])
        // filterBy[coluna] continua valendo e combina com os nomeados
        ->and($titulos('filterBy[produtos.status_id]=1&exclusivo=true'))->toBe(['Exclusivo ativo'])
        ->and($titulos("filterBy[categoria_id]={$b['categoria']->id}&filterBy[produtos.status_id]=1"))->toBe(['Exclusivo ativo']);
    $r = $this->getJson('/api/produtos/table?offset=0&limit=1&exclusivo=true&ativo=true')->assertOk();
    expect($r->json('total_items'))->toBe(1);
    $this->getJson('/api/produtos/table?exclusivo=talvez')->assertUnprocessable();
    $this->getJson('/api/produtos/table?segmento=999')->assertUnprocessable();
});

it('N2: depois de arvore_migrada, produto novo com marca/modelo segue nos chips do app antigo (filtros[...])', function () {
    actingAsAdmin();
    filtrosDeMoto();
    app(CategoriaArvoreService::class)->marcarEstado(CategoriaArvoreService::ESTADO_MIGRADA);
    $base = makeCatalogProduct();
    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Honda', 'status_id' => 1])->assertOk()->json('data');
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'Biz', 'parent_id' => $marca['id'], 'status_id' => 1])->assertOk()->json('data');

    $id = $this->postJson('/api/produtos', corpoProduto($base))->assertOk()->json('id');
    $this->putJson("/api/produtos/{$id}/categorias", ['categoria_ids' => [$modelo['id']]])->assertOk();

    $this->getJson('/api/produtos?filtros[marca_moto][]=honda')->assertOk()->assertJsonFragment(['id' => $id]);
    $this->getJson('/api/produtos?filtros[modelo_moto][]=biz')->assertOk()->assertJsonFragment(['id' => $id]);
});

it('N2: produto novo sem nada em "Onde aparece" cai no chip Universal do app antigo', function () {
    actingAsAdmin();
    filtrosDeMoto();
    createOpcao(Filtro::query()->where('slug', 'marca_moto')->first(), 'universal', 'Universal');
    app(CategoriaArvoreService::class)->marcarEstado(CategoriaArvoreService::ESTADO_MIGRADA);
    $base = makeCatalogProduct();

    $id = $this->postJson('/api/produtos', corpoProduto($base))->assertOk()->json('id');

    $this->getJson('/api/produtos?filtros[marca_moto][]=universal')->assertOk()->assertJsonFragment(['id' => $id]);
});

it('N2: antes da migração o produto novo não ganha Universal (o deploy deduz a marca pelo título)', function () {
    actingAsAdmin();
    filtrosDeMoto();
    createOpcao(Filtro::query()->where('slug', 'marca_moto')->first(), 'universal', 'Universal');
    $base = makeCatalogProduct();

    $id = $this->postJson('/api/produtos', corpoProduto($base))->assertOk()->json('id');

    $this->getJson('/api/produtos?filtros[marca_moto][]=universal')->assertOk()->assertJsonMissing(['id' => $id]);
});

it('preço aceita "15,90" e "1.590,00" e rejeita "15.90" (virava 1590)', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $corpo = fn (string $preco) => corpoProduto($base, ['quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => $preco]]]);

    $this->postJson('/api/produtos', $corpo('15,90'))->assertOk();
    $this->postJson('/api/produtos', $corpo('1.590,00'))->assertOk();
    $this->postJson('/api/produtos', $corpo('15.90'))->assertUnprocessable()->assertJsonValidationErrors('quantidades.0.price');
});
