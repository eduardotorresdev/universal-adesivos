<?php

// Facetas do app pela árvore (ADR 0022): GET categorias/facetas, categorias/contagens e /api/produtos?filtros[...].

it('keeps produtos response unchanged without facet params', function () {
    createCatalogProduto('Adesivo A');
    createCatalogProduto('Adesivo B');

    $this->getJson('/api/produtos')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'title', 'categoria_id', 'fotos', 'quantidades'],
            ],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
});

it('returns active filters with human year labels for the app', function () {
    $ano = createFiltro('ano', 'Ano');

    $capas = createTipo('capas');
    createTipo('sem-produtos');
    $ate2017 = createOpcao($ano, 'ate-2017', 'Até 2017', ['ano_inicio' => null, 'ano_fim' => 2017]);

    createCatalogProduto('Capa Biz', [$ate2017->id], $capas);

    $response = $this->getJson('/api/categorias/facetas')
        ->assertOk()
        ->assertJsonMissing(['slug' => 'sem-produtos']);

    $filtros = collect($response->json('data'))->keyBy('slug');

    expect(collect($response->json('data'))->first()['slug'])->toBe('tipo_produto')
        ->and($filtros['tipo_produto']['options'][0])->toBe([
            'id' => $capas->id, 'slug' => 'capas', 'label' => 'Capas', 'value' => 'capas', 'parent_slug' => null,
            'ano_inicio' => null, 'ano_fim' => null, 'metadata' => null, 'children' => [],
        ])
        ->and($filtros['tipo_produto']['options'])->toHaveCount(1)
        ->and($filtros['ano']['render_type'])->toBe('year_range')
        ->and($filtros['ano']['options'][0]['label'])->toBe('Até 2017');
});

it('returns cylinder groups with related motorcycle models', function () {
    $marca = createFiltro('marca_moto', 'Marca da moto');
    $modelo = createFiltro('modelo_moto', 'Modelo da moto', $marca);
    $cilindrada = createFiltro('cilindrada', 'Cilindrada', $modelo);

    $honda = createOpcao($marca, 'honda', 'Honda');
    $titan = createOpcao($modelo, 'titan', 'Titan', ['parent_id' => $honda->id]);
    $fan = createOpcao($modelo, 'fan', 'Fan', ['parent_id' => $honda->id]);
    $centoECinquenta = createOpcao($cilindrada, '150', '150');

    createCatalogProduto('Capa Titan 150', [$honda->id, $titan->id, $centoECinquenta->id]);
    createCatalogProduto('Capa Fan 150', [$honda->id, $fan->id, $centoECinquenta->id]);

    $response = $this->getJson('/api/categorias/facetas')->assertOk();
    $filtros = collect($response->json('data'))->keyBy('slug');

    expect($filtros['cilindrada']['groups'][0]['slug'])->toBe('150')
        ->and(collect($filtros['cilindrada']['groups'][0]['modelos'])->pluck('slug')->all())
        ->toEqual(['fan', 'titan']);
});

it('filters produtos with AND between filters and OR inside a filter', function () {
    $modelo = createFiltro('modelo_moto', 'Modelo da moto');

    $protetores = createTipo('protetores');
    $kitTank = createTipo('kit-tank');
    $honda = createOpcao('marca_moto', 'honda', 'Honda');
    $biz = createOpcao($modelo, 'biz', 'Biz', ['parent_id' => $honda->id]);
    $titan = createOpcao($modelo, 'titan', 'Titan', ['parent_id' => $honda->id]);

    $match = comCores(createCatalogProduto('Protetor Biz Vermelho', [$biz->id], $protetores), 'Vermelho');
    comCores(createCatalogProduto('Kit Tank Titan Vermelho', [$titan->id], $kitTank), 'Vermelho');
    comCores(createCatalogProduto('Protetor Titan Vermelho', [$titan->id], $protetores), 'Vermelho', 'Azul');
    comCores(createCatalogProduto('Protetor Biz Azul', [$biz->id], $protetores), 'Azul');

    $this->getJson('/api/produtos?filtros[tipo_produto][]=protetores&filtros[modelo_moto][]=biz&filtros[cor][]=vermelho')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $match->id);

    $this->getJson('/api/produtos?filtros[tipo_produto][]=protetores&filtros[tipo_produto][]=kit-tank&filtros[cor][]=vermelho')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);
});

it('returns a product preview and option counts for selected filters', function () {
    $modelo = createFiltro('modelo_moto', 'Modelo da moto');

    $protetores = createTipo('protetores');
    $honda = createOpcao('marca_moto', 'honda', 'Honda');
    $biz = createOpcao($modelo, 'biz', 'Biz', ['parent_id' => $honda->id]);
    $titan = createOpcao($modelo, 'titan', 'Titan', ['parent_id' => $honda->id]);

    $match = comCores(createCatalogProduto('Protetor Biz Vermelho', [$biz->id], $protetores), 'Vermelho');
    comCores(createCatalogProduto('Protetor Biz Azul', [$biz->id], $protetores), 'Azul');
    comCores(createCatalogProduto('Protetor Titan Vermelho', [$titan->id], $protetores), 'Vermelho');

    $response = $this->getJson('/api/categorias/contagens?filtros[tipo_produto][]=protetores&filtros[modelo_moto][]=biz&filtros[cor][]=vermelho')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.produtos.0.id', $match->id);

    $filtros = collect($response->json('data.filtros'))->keyBy('slug');
    $cores = collect($filtros['cor']['options'])->keyBy('slug');
    $modelos = collect($filtros['modelo_moto']['options'])->keyBy('slug');

    expect($filtros['tipo_produto']['options'][0])->toBe(['slug' => 'protetores', 'label' => 'Protetores', 'total' => 1, 'selected' => true, 'disabled' => false])
        ->and($cores['vermelho']['selected'])->toBeTrue()
        ->and($cores['vermelho']['total'])->toBe(1)
        ->and($cores['azul']['total'])->toBe(1)
        ->and($modelos['biz']['total'])->toBe(1)
        ->and($modelos['titan']['total'])->toBe(1);
});

it('filters year ranges by inclusive intersection', function () {
    $ano = createFiltro('ano', 'Ano');
    $rangeProduto = createOpcao($ano, '2018-2022', '2018 a 2022', ['ano_inicio' => 2018, 'ano_fim' => 2022]);
    createOpcao($ano, '2020-acima', '2020+', ['ano_inicio' => 2020, 'ano_fim' => null]);
    createOpcao($ano, 'ate-2017', 'Até 2017', ['ano_inicio' => null, 'ano_fim' => 2017]);

    $produto = createCatalogProduto('Protetor Biz 2018 a 2022', [$rangeProduto->id]);

    $this->getJson('/api/produtos?filtros[ano][]=2020-acima')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $produto->id);

    $this->getJson('/api/produtos?filtros[ano][]=ate-2017')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('returns validation errors for invalid facet params', function () {
    $this->getJson('/api/produtos?filtros=invalido')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['filtros']);

    $this->getJson('/api/produtos?filtros[inexistente][]=capas')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['filtros.inexistente']);

    $this->getJson('/api/produtos?filtros[tipo_produto][]=capas')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['filtros.tipo_produto']);
});

it('esconde do visitante a opção de filtro e a contagem de produtos exclusivos (#181)', function () {
    $adesivos = createTipo('adesivos-moto', 'Adesivos de moto');
    $capas = createTipo('capas');

    $exclusivo = createCatalogProduto('Adesivo Titan', [], $adesivos);
    createCatalogProduto('Capa Biz', [], $capas);
    $segmento = createSegmento();
    $segmento->produtos()->attach($exclusivo->id);

    $slugs = fn () => collect($this->getJson('/api/categorias/facetas')->assertOk()->json('data.0.options'))->pluck('slug')->all();
    expect($slugs())->toBe(['capas']);

    $this->getJson('/api/categorias/contagens?filtros[tipo_produto][]=adesivos-moto')
        ->assertOk()
        ->assertJsonPath('data.total', 0);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    expect($slugs())->toBe(['adesivos-moto', 'capas']);
    $this->getJson('/api/categorias/contagens?filtros[tipo_produto][]=adesivos-moto')->assertJsonPath('data.total', 1);
});

it('marca Universal casa também o produto sem marca (a mesma regra da navegação)', function () {
    $universal = createOpcao('marca_moto', 'universal', 'Universal');
    $honda = createOpcao('marca_moto', 'honda', 'Honda');
    $semMarca = createCatalogProduto('Chaveiro');
    $comUniversal = createCatalogProduto('Adesivo universal', [$universal->id]);
    createCatalogProduto('Adesivo Honda', [$honda->id]);

    expect(collect($this->getJson('/api/produtos?filtros[marca_moto][]=universal')->assertOk()->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$semMarca->id, $comUniversal->id])->sort()->values()->all());
    $this->getJson('/api/categorias/contagens?filtros[marca_moto][]=universal')->assertOk()->assertJsonPath('data.total', 2);
});

it('opção desativada existe (200, lista vazia) e slug inexistente é 422', function () {
    createOpcao('tema', 'chamas', 'Chamas', ['is_active' => false]);
    // Cor que só existe num produto inativo: a opção existe, mas não casa nada visível.
    comCores(createCatalogProduto('Inativo vermelho'), 'Vermelho')->update(['status_id' => 2]);

    $this->getJson('/api/produtos?filtros[tema][]=chamas')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/produtos?filtros[cor][]=vermelho')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/produtos?filtros[cor][]=roxo')->assertUnprocessable()->assertJsonValidationErrors(['filtros.cor']);
});

it('aliases do app vc≤15: /api/filtros e /api/filtros/previews devolvem o mesmo JSON das rotas novas', function () {
    $marca = createFiltro('marca_moto', 'Marca da moto');
    $honda = createOpcao($marca, 'honda', 'Honda');
    createCatalogProduto('Protetor Honda', [$honda->id]);
    createCatalogProduto('Outro');

    expect($this->getJson('/api/filtros')->assertOk()->json())->toBe($this->getJson('/api/categorias/facetas')->json());
    $q = '?filtros[marca_moto][]=honda&preview_limit=2';
    expect($this->getJson('/api/filtros/previews'.$q)->assertOk()->json())->toBe($this->getJson('/api/categorias/contagens'.$q)->json())
        ->and($this->getJson('/api/filtros/previews'.$q)->json('data.total'))->toBe(1);
});

it('ordena por título como a collation do legado: sem caixa ("Cb Twister" antes de "CBR 250")', function () {
    $honda = createOpcao('marca_moto', 'honda', 'Honda');
    $cbr = createOpcao('modelo_moto', 'cbr-250', 'CBR 250', ['parent_id' => $honda->id]);
    $cb = createOpcao('modelo_moto', 'cb-twister', 'Cb Twister', ['parent_id' => $honda->id]);
    $c250 = createOpcao('cilindrada', '250', '250');
    createCatalogProduto('Tank CBR', [$honda->id, $cbr->id, $c250->id]);
    createCatalogProduto('Tank Twister', [$honda->id, $cb->id, $c250->id]);

    $facetas = collect($this->getJson('/api/categorias/facetas')->assertOk()->json('data'))->keyBy('slug');
    expect(collect($facetas['modelo_moto']['options'])->pluck('slug')->all())->toBe(['cb-twister', 'cbr-250'])
        ->and(collect($facetas['cilindrada']['groups'][0]['modelos'])->pluck('slug')->all())->toBe(['cb-twister', 'cbr-250']);
});
