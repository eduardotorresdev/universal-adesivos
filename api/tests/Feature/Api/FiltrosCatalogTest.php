<?php

use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Services\FiltroSyncService;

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

    $response = $this->getJson('/api/filtros')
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

    $response = $this->getJson('/api/filtros')->assertOk();
    $filtros = collect($response->json('data'))->keyBy('slug');

    expect($filtros['cilindrada']['groups'][0]['slug'])->toBe('150')
        ->and(collect($filtros['cilindrada']['groups'][0]['modelos'])->pluck('slug')->all())
        ->toEqual(['fan', 'titan']);
});

it('filters produtos with AND between filters and OR inside a filter', function () {
    $modelo = createFiltro('modelo_moto', 'Modelo da moto');
    $cor = createFiltro('cor', 'Cor');

    $protetores = createTipo('protetores');
    $kitTank = createTipo('kit-tank');
    $biz = createOpcao($modelo, 'biz', 'Biz');
    $titan = createOpcao($modelo, 'titan', 'Titan');
    $vermelho = createOpcao($cor, 'vermelho', 'Vermelho');

    $match = createCatalogProduto('Protetor Biz Vermelho', [$biz->id, $vermelho->id], $protetores);
    createCatalogProduto('Kit Tank Titan Vermelho', [$titan->id, $vermelho->id], $kitTank);
    createCatalogProduto('Protetor Titan Vermelho', [$titan->id, $vermelho->id], $protetores);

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
    $cor = createFiltro('cor', 'Cor');

    $protetores = createTipo('protetores');
    $biz = createOpcao($modelo, 'biz', 'Biz');
    $titan = createOpcao($modelo, 'titan', 'Titan');
    $vermelho = createOpcao($cor, 'vermelho', 'Vermelho');
    $azul = createOpcao($cor, 'azul', 'Azul');

    $match = createCatalogProduto('Protetor Biz Vermelho', [$biz->id, $vermelho->id], $protetores);
    createCatalogProduto('Protetor Biz Azul', [$biz->id, $azul->id], $protetores);
    createCatalogProduto('Protetor Titan Vermelho', [$titan->id, $vermelho->id], $protetores);

    $response = $this->getJson('/api/filtros/previews?filtros[tipo_produto][]=protetores&filtros[modelo_moto][]=biz&filtros[cor][]=vermelho')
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

it('keeps motorcycle brands out of visual themes in the default taxonomy', function () {
    app(FiltroSyncService::class)->syncDefaults();

    $temaId = Filtro::query()->where('slug', 'tema')->value('id');
    $marcaId = Filtro::query()->where('slug', 'marca_moto')->value('id');

    expect(FiltroOpcao::query()->where('filtro_id', $marcaId)->where('slug', 'yamaha')->where('is_active', true)->exists())->toBeTrue()
        ->and(FiltroOpcao::query()->where('filtro_id', $temaId)->where('slug', 'yamaha')->where('is_active', true)->exists())->toBeFalse()
        ->and(FiltroOpcao::query()->where('filtro_id', $temaId)->where('slug', 'honda')->where('is_active', true)->exists())->toBeFalse();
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

    $slugs = fn () => collect($this->getJson('/api/filtros')->assertOk()->json('data.0.options'))->pluck('slug')->all();
    expect($slugs())->toBe(['capas']);

    $this->getJson('/api/filtros/previews?filtros[tipo_produto][]=adesivos-moto')
        ->assertOk()
        ->assertJsonPath('data.total', 0);

    $cliente = actingAsCliente();
    $segmento->clientes()->attach($cliente->id);
    expect($slugs())->toBe(['adesivos-moto', 'capas']);
    $this->getJson('/api/filtros/previews?filtros[tipo_produto][]=adesivos-moto')->assertJsonPath('data.total', 1);
});
