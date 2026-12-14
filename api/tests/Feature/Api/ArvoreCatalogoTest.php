<?php

use App\Models\Categoria;
use App\Models\Produto;
use App\Models\Segmento;
use App\Services\CategoriaArvoreService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ADR 0022: árvore Tipo > Marca > Modelo sobre o de-para (fixtures sintéticas das 23 subcategorias, no estado de prod
// depois do passo 1 da migração: CBR 250 e o ano 2018 a 2024 já existem), segmento herdado e CRUD de nós.

/** @return array<string, array{0:string, 1:bool, 2:array<int, array>}> subcategoria => [pai, ativa, produtos[título, ...marcações]] */
function deParaFixture(): array
{
    $h = 'marca_moto:honda';
    $u = 'marca_moto:universal';
    $y = 'marca_moto:yamaha';
    $m = fn ($s) => "modelo_moto:$s";

    return [
        'ADESIVO PROTETOR BIZ 18/24' => ['Protetores', true, [['Protetor Biz 18/24 a', $h, $m('biz'), 'ano:2018-2024'], ['Protetor Biz 18/24 b', $h, $m('biz'), 'ano:2018-2024']]],
        'ADESIVO PROTETOR BIZ 25/26' => ['Protetores', true, [['Protetor Biz 25/26 hu', $h, $u, $m('biz')], ['Protetor Biz 25/26 h', $h, $m('biz')]]],
        'ADESIVO PROTETOR BIZ 125 4pç até 2017' => ['Protetores', false, [['Protetor Biz 125 4pc oculto', $h, $m('biz'), 'cilindrada:125', 'ano:ate-2017']]],
        'ADESIVO PROTETOR BIZ 125 09/10' => ['Protetores', true, [['Protetor Biz 125 09/10', $h, $m('biz'), 'cilindrada:125', 'ano:2009-2010']]],
        'ADESIVO PROTETOR BIZ 100/125 2pç até 2017' => ['Protetores', false, [['Protetor Biz 100/125 oculto', $h, $m('biz'), 'cilindrada:125', 'ano:ate-2017']]],
        'ADESIVO PROT. POP 110i' => ['Protetores', true, [['Protetor Pop universal', $u, $m('pop')], ['Protetor Pop honda', $h, $m('pop')]]],
        'ADESIVO PROTETOR BIZ 100 2007' => ['Protetores', false, [['Protetor Biz 100 2007 oculto', $h, $m('biz'), 'cilindrada:100', 'ano:ate-2007']]],
        'ADESIVO PROTETOR BIZ 125 2008' => ['Protetores', false, [['Protetor Biz 125 2008 oculto', $h, $m('biz'), 'cilindrada:125', 'ano:2008']]],
        'ADESIVO PROT. TANK MOD. GRAVATA' => ['Kit tank', true, [['Gravata universal', $u], ['Gravata fan titan', $h, $m('fan'), $m('titan'), 'cilindrada:150'], ['Gravata cg', $h, $m('cg'), 'cilindrada:125']]],
        'ADESIVO PROT. TANK G 160/CBR 250' => ['Kit tank', true, [['Tank G160 CBR250 a', $h, $m('cb-twister'), $m('titan'), $m('cbr-250'), 'cilindrada:160', 'cilindrada:250'], ['Tank G160 CBR250 b', $h, $m('cb-twister'), $m('titan'), $m('cbr-250'), 'cilindrada:250']]],
        'ADESIVO PROT. TANK BROS 160/XRE 190' => ['Kit tank', true, [['Tank Bros Xre', $h, $m('bros'), $m('xre'), 'cilindrada:160', 'cilindrada:190']]],
        'ADESIVO PROT. TANK CB250/TWIST PERS.' => ['Kit tank', true, [['Tank Twister pers', $h, $m('cb-twister'), 'cilindrada:250']]],
        'ADESIVO PROT. TANK BROS 150' => ['Kit tank', true, [['Tank Bros 150', $h, $m('bros'), 'cilindrada:150']]],
        'ADESIVO PROT. TANK TITAN 150' => ['Kit tank', true, [['Tank Titan 150', $h, $m('titan'), 'cilindrada:150']]],
        'CAPA BANCO MOD ORIGINAL' => ['Capas', true, [['Capa original biz', $h, $m('biz'), 'cilindrada:125'], ['Capa original lander', $y, $m('lander')], ['Capa original universal', $u], ['Capa original fan titan', $h, $m('fan'), $m('titan')]]],
        'CAPA DE BANCO PERSONALIZADA' => ['Capas', true, [['Capa pers honda', $h], ['Capa pers yamaha', $y], ['Capa pers bros titan', $h, $m('bros'), $m('titan')]]],
        'CAPA BANCO BEJE' => ['Capas', false, [['Capa beje oculta', $h, $m('bros'), 'tema:bege']]],
        'CAPA BANCO VERMELHA' => ['Capas', false, [['Capa vermelha oculta', $h, $m('pop'), 'tema:vermelho']]],
        'ADESIVOS DIVERSOS' => ['Adesivos', true, [['Adesivo diverso universal', $u], ['Adesivo diverso biz', $h, $m('biz')]]],
        'CARTEIRA P/ DOCUMENTOS' => ['Porta documentos', true, [['Carteira universal', $u], ['Carteira yamaha', $y], ['Carteira honda bros', $h, $m('bros'), 'cilindrada:160']]],
        'ADESIVOS DE RODA' => ['Rodas', true, [['Roda universal', $u], ['Roda twister', $h, $m('cb-twister'), 'cilindrada:300']]],
        'PRODUTOS VARIADOS' => ['Utilitários', true, [['Variado universal', $u], ['Variado universal twister', $u, $m('cb-twister')], ['Variado biz pop', $h, $m('biz'), $m('pop')], ['Variado yamaha fazer', $y, $m('fazer')]]],
        'COLETE INFANTIL' => ['Vestuário', true, [['Colete infantil', $u], ['Colete infantil exclusivo', $u]]],
    ];
}

/** Taxonomia de detalhe usada pelo de-para (como em prod): faceta => [slug => [título, pai, metadata]]. */
const TAXONOMIA_DEPARA = [
    'marca_moto' => ['universal' => ['Universal'], 'honda' => ['Honda'], 'yamaha' => ['Yamaha']],
    'modelo_moto' => ['biz' => ['Biz', 'honda'], 'pop' => ['Pop', 'honda'], 'fan' => ['Fan', 'honda'], 'titan' => ['Titan', 'honda'], 'cg' => ['Cg', 'honda'],
        'cb-twister' => ['Cb Twister', 'honda'], 'bros' => ['Bros', 'honda'], 'xre' => ['Xre', 'honda'], 'cbr-250' => ['CBR 250', 'honda'],
        'lander' => ['Lander', 'yamaha'], 'fazer' => ['Fazer', 'yamaha']],
    'cilindrada' => ['100' => ['100'], '125' => ['125'], '150' => ['150'], '160' => ['160'], '190' => ['190'], '250' => ['250'], '300' => ['300']],
    'ano' => ['ate-2007' => ['Até 2007', null, ['ano_fim' => 2007]], '2008' => ['2008', null, ['ano_inicio' => 2008, 'ano_fim' => 2008]],
        '2009-2010' => ['2009 a 2010', null, ['ano_inicio' => 2009, 'ano_fim' => 2010]], 'ate-2017' => ['Até 2017', null, ['ano_fim' => 2017]],
        '2018-2024' => ['2018 a 2024', null, ['ano_inicio' => 2018, 'ano_fim' => 2024]]],
    'tema' => ['bege' => ['Bege'], 'vermelho' => ['Vermelho']],
];

/** Cria o de-para inteiro: taxonomia de detalhe (nós), 8 tipos + Guidão + Faixas, 23 subcategorias e produtos. */
function montarDePara(): array
{
    seedCatalogStatus();
    $opcao = [];
    foreach (TAXONOMIA_DEPARA as $faceta => $itens) {
        foreach ($itens as $slug => $d) {
            $opcao["$faceta:$slug"] = createOpcao($faceta, (string) $slug, $d[0], ['parent_id' => isset($d[1]) ? $opcao['marca_moto:'.$d[1]]->id : null, 'metadata' => $d[2] ?? []]
                + (isset($d[2]['ano_inicio']) || isset($d[2]['ano_fim']) ? ['ano_inicio' => $d[2]['ano_inicio'] ?? null, 'ano_fim' => $d[2]['ano_fim'] ?? null] : []));
        }
    }
    $pais = [];
    $produtos = [];
    foreach (['Protetores', 'Kit tank', 'Capas', 'Adesivos', 'Porta documentos', 'Rodas', 'Utilitários', 'Vestuário', 'Guidão', 'KIT FAIXAS ADESIVAS'] as $i => $titulo) {
        $pais[$titulo] = createTipo(Str::slug($titulo), $titulo, null, ['ordem' => $i]);
    }
    $novo = function (string $titulo, array $marcas, $categoria, int $status = 1) use ($opcao, &$produtos) {
        $p = Produto::create(['title' => $titulo, 'status_id' => $status, 'categoria_id' => $categoria->id]);
        $p->Nos()->syncWithPivotValues(array_map(fn ($s) => $opcao[$s]->id, $marcas), ['origem' => 'manual']);

        return $produtos[$titulo] = $p;
    };
    foreach (deParaFixture() as $titulo => [$pai, $ativa, $itens]) {
        $sub = createTipo(Str::slug($titulo), $titulo, $pais[$pai], ['status_id' => $ativa ? 1 : 2]);
        foreach ($itens as $item) {
            $novo(array_shift($item), $item, $sub);
        }
    }
    // 1º nível, direto (de-para seção 3)
    $novo('Guidão universal', ['marca_moto:universal'], $pais['Guidão']);
    $novo('Guidão fan titan', ['marca_moto:honda', 'modelo_moto:fan', 'modelo_moto:titan', 'cilindrada:150'], $pais['Guidão']);
    $novo('Guidão universal e honda biz', ['marca_moto:universal', 'marca_moto:honda', 'modelo_moto:biz'], $pais['Guidão'], 2);
    for ($i = 1; $i <= 7; $i++) {
        $novo("Faixa Bros $i", ['marca_moto:honda', 'modelo_moto:bros', 'cilindrada:125'], $pais['KIT FAIXAS ADESIVAS']);
    }
    $segmento3 = Segmento::create(['nome' => 'Faixas', 'ativo' => true]);
    DB::table('categoria_segmento')->insert(['categoria_id' => $pais['KIT FAIXAS ADESIVAS']->id, 'segmento_id' => $segmento3->id, 'created_at' => now(), 'updated_at' => now()]);
    foreach (range(1, 7) as $i) {
        $segmento3->produtos()->attach($produtos["Faixa Bros $i"]->id, ['origem' => 'categoria']);
    }
    // exclusivo dentro de uma subcategoria a ser migrada
    $segmentoB = Segmento::create(['nome' => 'Clube', 'ativo' => true]);
    $segmentoB->produtos()->attach($produtos['Colete infantil exclusivo']->id);

    return compact('pais', 'produtos', 'segmento3', 'segmentoB');
}

function semOQueMuda(array $filtros): array
{
    $tira = ['cbr-250', '2018-2022', '2018-2024'];
    $limpa = function ($opcoes) use (&$limpa, $tira) {
        return collect($opcoes)->reject(fn ($o) => in_array($o['slug'], $tira, true))->map(fn ($o) => array_merge($o, ['children' => $limpa($o['children'])]))->values()->all();
    };

    return collect($filtros)->map(function ($f) use ($limpa, $tira) {
        $f['options'] = $limpa($f['options']);
        $f['groups'] = collect($f['groups'])->map(fn ($g) => array_merge($g, ['modelos' => collect($g['modelos'])->reject(fn ($m) => in_array($m['slug'], $tira, true))->values()->all()]))->all();

        return $f;
    })->all();
}

/**
 * Estado de prod depois do `--finalizar` (o comando saiu com os filtros legados): produtos das subcategorias ativas vão
 * para o tipo-pai com o vínculo `legado`, e as 23 subcategorias ficam desativadas (nunca apagadas) e marcadas.
 */
function finalizarDePara(array $f): void
{
    foreach (array_keys(deParaFixture()) as $titulo) {
        $sub = Categoria::firstWhere('slug', Str::slug($titulo));
        $ativa = (int) $sub->status_id === 1;
        if ($ativa) {
            foreach (Produto::withTrashed()->where('categoria_id', $sub->id)->pluck('id') as $pid) {
                DB::table('categoria_produto')->insert(['categoria_id' => $sub->id, 'produto_id' => $pid, 'origem' => 'legado', 'created_at' => now(), 'updated_at' => now()]);
            }
            Produto::withTrashed()->where('categoria_id', $sub->id)->update(['categoria_id' => $sub->parent_id]);
        }
        $sub->forceFill(['status_id' => 2, 'metadata' => ['migracao_arvore' => ['ativa_antes' => $ativa, 'pai_id' => $sub->parent_id]]])->save();
    }
}

function facetasJson(): array
{
    return test()->getJson('/api/categorias/facetas')->assertOk()->json('data');
}

function idsDoFiltro(array $query): array
{
    return collect(test()->getJson('/api/produtos?per_page=100&'.http_build_query($query))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
}

it('a subcategoria antiga segue achável por categoria_slug (vínculo legado) e o produto devolve o tipo-pai', function () {
    $f = montarDePara();
    $antes = idsDoFiltro(['categoria_slug' => 'adesivo-protetor-biz-1824']);

    finalizarDePara($f);

    expect($antes)->toHaveCount(2)->and(idsDoFiltro(['categoria_slug' => 'adesivo-protetor-biz-1824']))->toBe($antes);
    $this->getJson('/api/produtos/'.$f['produtos']['Protetor Biz 18/24 a']->id)->assertOk()->assertJsonPath('data.categoria.slug', 'protetores');
});

it('navegação Tipo > Marca > Modelo deriva das marcações, com as regras do de-para', function () {
    $f = montarDePara();

    $arvore = collect($this->getJson('/api/categorias/arvores')->assertOk()->json('data'))->keyBy('title');
    $marcas = fn ($tipo) => collect($arvore[$tipo]['marcas'])->keyBy('title');
    $modelos = fn ($tipo, $marca) => collect($marcas($tipo)[$marca]['modelos'])->mapWithKeys(fn ($m) => [$m['title'] => $m['produtos']])->all();

    // BIZ 25/26: "Honda e Universal com modelo" fica só no modelo; Universal nem aparece em Protetores.
    expect($modelos('Protetores', 'Honda'))->toBe(['Biz' => 5, 'Pop' => 2])
        ->and($marcas('Protetores')->keys()->all())->toBe(['Honda'])
        // Pop com marca Universal + modelo Pop (sem marca Honda): vai para Honda > Pop (o dono do modelo)
        ->and($modelos('Protetores', 'Honda')['Pop'])->toBe(2);
    // 2+ modelos: aparece em todos (Bros+Xre, Fan+Titan, G160 em Cb Twister e Titan)
    expect($modelos('Kit tank', 'Honda'))->toEqual(['Bros' => 2, 'Cb Twister' => 3, 'Cg' => 1, 'Fan' => 1, 'Titan' => 4, 'Xre' => 1, 'CBR 250' => 2])
        // sem modelo: fica na marca / Universal
        ->and($marcas('Kit tank')['Universal']['produtos'])->toBe(1)->and($marcas('Kit tank')['Universal']['modelos'])->toBe([])
        ->and($marcas('Capas')['Yamaha']['produtos'])->toBe(2)->and($marcas('Adesivos')['Universal']['produtos'])->toBe(1);
    // caso ambíguo: marca Universal + modelo Cb Twister (de-para: "Universal > Cb Twister") -> Honda > Cb Twister
    expect($modelos('Utilitários', 'Honda'))->toHaveKey('Cb Twister')->and($marcas('Utilitários')['Universal']['produtos'])->toBe(1);
    // escondidos e inativos não entram (R5); tipo sem produto visível não aparece
    expect($arvore->keys()->all())->not->toContain('KIT FAIXAS ADESIVAS')
        ->and($modelos('Capas', 'Honda'))->not->toHaveKey('Pop');
});

it('lista os produtos do nó com o mesmo corte da árvore e respeita o filtro de tipo', function () {
    $f = montarDePara();
    $arvore = collect($this->getJson('/api/categorias/arvores')->assertOk()->json('data'))->keyBy('title');
    $honda = collect($arvore['Protetores']['marcas'])->firstWhere('title', 'Honda');
    $biz = collect($honda['modelos'])->firstWhere('title', 'Biz');

    $lista = $this->getJson("/api/categorias/{$biz['id']}/produtos?tipo_id={$arvore['Protetores']['id']}")->assertOk();

    expect($lista->json('meta.total'))->toBe($biz['produtos'])
        ->and(collect($lista->json('data'))->pluck('title')->sort()->values()->all())->toBe(['Protetor Biz 125 09/10', 'Protetor Biz 18/24 a', 'Protetor Biz 18/24 b', 'Protetor Biz 25/26 h', 'Protetor Biz 25/26 hu']);
    // Biz fora de Protetores (Capas, Adesivos...) não entra quando `tipo_id` restringe
    expect(collect($lista->json('data'))->every(fn ($p) => ($p['categoria']['parent_id'] ?? $p['categoria_id']) === $arvore['Protetores']['id']))->toBeTrue();
    $this->getJson("/api/categorias/{$biz['id']}/produtos")->assertOk()->assertJsonPath('meta.total', fn ($t) => $t > $biz['produtos']);
});

it('KIT FAIXAS ADESIVAS segue visível só para o segmento 3, antes e depois da migração', function () {
    $f = montarDePara();
    $membro = createCliente();
    $f['segmento3']->clientes()->attach($membro->id);
    $titulos = collect(range(1, 7))->map(fn ($i) => "Faixa Bros $i")->all();
    $ver = fn () => collect($this->getJson('/api/produtos?per_page=100&categoria_slug=kit-faixas-adesivas')->json('data'))->pluck('title')->sort()->values()->all();

    expect($ver())->toBe([]);
    finalizarDePara($f);
    expect($ver())->toBe([]);

    $this->actingAs($membro, 'sanctum');
    expect($ver())->toBe($titulos);
    $nos = collect($this->actingAs(createAdminUser(), 'sanctum')->getJson('/api/categorias/nos?grupo=tipo')->assertOk()->json('data'))->keyBy('title');
    expect($nos['KIT FAIXAS ADESIVAS']['visibilidade'])->toMatchArray(['produtos' => 7, 'exclusivos' => 7, 'visivel_para_visitante' => false])
        ->and($nos['KIT FAIXAS ADESIVAS']['visibilidade']['motivo'])->toBe('7 produtos, todos exclusivos de Faixas');
});

it('o produto exclusivo de subcategoria continua exclusivo depois de ir para o pai', function () {
    $f = montarDePara();
    finalizarDePara($f);

    expect(DB::table('produto_segmento')->where('produto_id', $f['produtos']['Colete infantil exclusivo']->id)->where('segmento_id', $f['segmentoB']->id)->exists())->toBeTrue();
    $this->getJson('/api/produtos/'.$f['produtos']['Colete infantil exclusivo']->id)->assertNotFound();
});

it('segmento num nó vale para os descendentes; produto que entra no nó entra no segmento e o que sai, sai', function () {
    actingAsAdmin();
    $base = makeCatalogProduct();
    $pai = createTipo('protetores');
    $filha = createTipo('biz', 'Biz', $pai);
    $outro = createTipo('capas');
    $segmento = Segmento::create(['nome' => 'Clube', 'ativo' => true]);
    $dentro = createCatalogProduto('Dentro da filha', [], $filha);
    $fora = createCatalogProduto('Fora', [], $outro);

    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $pai->id])->assertOk()->assertJsonPath('vinculados', 1);
    expect(DB::table('produto_segmento')->where('segmento_id', $segmento->id)->pluck('produto_id')->all())->toBe([$dentro->id]);

    $payload = fn ($cat) => ['title' => 'Fora', 'description' => null, 'status_id' => 1, 'categoria_id' => $cat->id,
        'fotos' => [['id' => createFoto()->id]], 'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '30,00']]];
    $this->putJson("/api/produtos/{$fora->id}", $payload($filha))->assertOk();
    expect($segmento->produtos()->pluck('produtos.id')->sort()->values()->all())->toBe([$dentro->id, $fora->id]);

    $this->putJson("/api/produtos/{$fora->id}", $payload($outro))->assertOk();
    expect($segmento->produtos()->pluck('produtos.id')->all())->toBe([$dentro->id]);

    // vínculo manual nunca é tirado por sair do nó
    $segmento->produtos()->attach($fora->id);
    $this->putJson("/api/produtos/{$fora->id}", $payload($filha))->assertOk();
    $this->putJson("/api/produtos/{$fora->id}", $payload($outro))->assertOk();
    expect($segmento->produtos()->pluck('produtos.id')->sort()->values()->all())->toBe([$dentro->id, $fora->id]);

    // desvincular o nó solta só quem veio por ele
    $this->deleteJson("/api/segmentos/{$segmento->id}/categorias/{$pai->id}")->assertOk();
    expect($segmento->produtos()->pluck('produtos.id')->all())->toBe([$fora->id]);
});

it('segmento num nó de moto (qualquer grupo) vale para os produtos ligados a ele e aos filhos', function () {
    actingAsAdmin();
    $f = montarDePara();
    $honda = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', 'honda')->firstOrFail();
    $ids = app(CategoriaArvoreService::class)->produtoIdsDoNo($honda->id);

    $this->postJson("/api/segmentos/{$f['segmentoB']->id}/categorias", ['categoria_id' => $honda->id])->assertOk();

    expect($ids)->not->toBeEmpty()
        ->and(DB::table('produto_segmento')->where('segmento_id', $f['segmentoB']->id)->whereIn('produto_id', $ids)->count())->toBe($ids->count());
    $this->getJson("/api/segmentos/{$f['segmentoB']->id}/categorias")->assertOk()->assertJsonPath('0.grupo', 'moto');
});

it('PUT /api/produtos/{id}/categorias liga nós (com a marca ancestral) e o produto entra no filtro', function () {
    actingAsAdmin();
    $f = montarDePara();
    $produto = $f['produtos']['Gravata universal'];
    $titan = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', 'titan')->firstOrFail();

    $this->putJson("/api/produtos/{$produto->id}/categorias", ['categoria_ids' => [$titan->id]])->assertOk();

    $nos = $produto->Nos()->get()->map(fn ($n) => $n->grupo.':'.$n->slug)->all();
    expect($nos)->toContain('moto:titan', 'moto:honda')
        ->and(idsDoFiltro(['filtros' => ['modelo_moto' => ['titan']]]))->toContain($produto->id);
    $this->getJson("/api/produtos/{$produto->id}/categorias")->assertOk()->assertJsonPath('categoria_ids.0', fn ($id) => $id > 0);

    $this->putJson("/api/produtos/{$produto->id}/categorias", ['categoria_ids' => []])->assertOk();
    expect($produto->Nos()->wherePivot('origem', 'manual')->count())->toBe(0);
});

function estadoDoProduto(int $id): array
{
    return [
        'categoria_produto' => DB::table('categoria_produto')->where('produto_id', $id)->orderBy('categoria_id')->get(['categoria_id', 'origem'])->map(fn ($r) => (array) $r)->all(),
        'segmentos' => DB::table('produto_segmento')->where('produto_id', $id)->orderBy('segmento_id')->get(['segmento_id', 'origem'])->map(fn ($r) => (array) $r)->all(),
    ];
}

it('GET produtos/{id}/categorias não devolve o vínculo legado (subcategoria de origem)', function () {
    actingAsAdmin();
    $f = montarDePara();
    finalizarDePara($f);
    $p = $f['produtos']['Gravata fan titan'];
    $sub = Categoria::firstWhere('slug', 'adesivo-prot-tank-mod-gravata');

    expect(DB::table('categoria_produto')->where('produto_id', $p->id)->where('categoria_id', $sub->id)->where('origem', 'legado')->exists())->toBeTrue();
    $ids = $this->getJson("/api/produtos/{$p->id}/categorias")->assertOk()->json('categoria_ids');

    expect($ids)->not->toContain($sub->id)
        ->and(Categoria::withoutGlobalScope('grupo')->whereIn('id', $ids)->where('grupo', 'tipo')->count())->toBe(0);
});

it('reenviar no PUT exatamente o que o GET devolveu é no-op (Universal sem Honda, legado escondido, segmento)', function () {
    actingAsAdmin();
    $f = montarDePara();
    finalizarDePara($f);

    // Pop universal: marca Universal + modelo Pop SEM a marca Honda; Gravata: vários modelos + vínculo legado; Colete: segmento manual; Faixa: segmento herdado.
    foreach (['Protetor Pop universal', 'Gravata fan titan', 'Colete infantil exclusivo', 'Faixa Bros 1'] as $titulo) {
        $p = $f['produtos'][$titulo];
        $antes = estadoDoProduto($p->id);
        $get = $this->getJson("/api/produtos/{$p->id}/categorias")->assertOk()->json('categoria_ids');

        $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => $get])->assertOk();

        expect(estadoDoProduto($p->id))->toBe($antes, $titulo)
            ->and($this->getJson("/api/produtos/{$p->id}/categorias")->json('categoria_ids'))->toBe($get, $titulo);
    }
    expect(idsDoFiltro(['filtros' => ['marca_moto' => ['universal'], 'modelo_moto' => ['pop']]]))->toContain($f['produtos']['Protetor Pop universal']->id);
});

it('DELETE de categoria com produtos ligados responde 422 com N e não apaga; sem produtos apaga', function () {
    actingAsAdmin();
    $tipo = createTipo('capas');
    $extra = createTipo('guidao');
    $p = createCatalogProduto('Capa Biz', [], $tipo);
    $q = createCatalogProduto('Capa Fan', [], createTipo('rodas'));
    DB::table('categoria_produto')->insert(['categoria_id' => $tipo->id, 'produto_id' => $q->id, 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

    $this->deleteJson("/api/categorias/nos/{$tipo->id}")->assertUnprocessable()
        ->assertJsonPath('message', 'Esta categoria tem 2 produtos. Mova os produtos para outra categoria antes de apagá-la.');
    expect(Categoria::find($tipo->id))->not->toBeNull()->and(Produto::vivo()->find($p->id))->not->toBeNull();

    // categoria sem produto apaga; produto apagado não conta
    $this->deleteJson("/api/categorias/nos/{$extra->id}")->assertOk();
    $q->delete();
    $p->delete();
    $this->deleteJson("/api/categorias/nos/{$tipo->id}")->assertOk();
});

it('POST /api/produtos devolve o id (aditivo) e o produto novo já aceita vínculo de nós', function () {
    actingAsAdmin();
    $f = montarDePara();
    $base = makeCatalogProduct();
    $titan = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', 'titan')->firstOrFail();

    $r = $this->postJson('/api/produtos', ['title' => 'Novo produto', 'description' => null, 'status_id' => 1, 'categoria_id' => $base['categoria']->id,
        'fotos' => [['id' => createFoto()->id]], 'quantidades' => [['quantidade_tipo_id' => $base['tipo']->id, 'quantidade' => 1, 'prev_price' => null, 'price' => '30,00']]])->assertOk()->assertJsonPath('message', 'Produto cadastrado com sucesso');

    expect($r->json('id'))->toBeInt()->and(Produto::find($r->json('id')))->not->toBeNull();
    $this->putJson('/api/produtos/'.$r->json('id').'/categorias', ['categoria_ids' => [$titan->id]])->assertOk();
});

it('GET /api/produtos/table filtra por nós (OU no grupo, E entre grupos) com total e páginas corretos', function () {
    actingAsAdmin();
    montarDePara();
    $no = fn ($g, $s) => Categoria::withoutGlobalScope('grupo')->where('grupo', $g)->where('slug', $s)->firstOrFail()->id;
    $com = fn (array $nos) => DB::table('categoria_produto')->whereIn('categoria_id', $nos)->distinct()->pluck('produto_id');
    $tabela = fn (array $nos, string $extra = '') => $this->getJson('/api/produtos/table?offset=0&limit=2&orderColumn=title&orderDir=asc&'.http_build_query(['categoria_nos' => $nos]).$extra)->assertOk();

    // um modelo, com paginação de 2 em 2
    $biz = $com([$no('moto', 'biz')]);
    $r = $tabela([$no('moto', 'biz')]);
    expect($r->json('total_items'))->toBe($biz->count())->and($r->json('page_count'))->toBe((int) ceil($biz->count() / 2))->and($r->json('records'))->toHaveCount(2);

    // OU dentro do grupo moto (biz ou titan)
    $ou = $com([$no('moto', 'biz'), $no('moto', 'titan')]);
    expect($tabela([$no('moto', 'biz'), $no('moto', 'titan')])->json('total_items'))->toBe($ou->count());

    // E entre grupos (modelo biz E cilindrada 125)
    $e = $com([$no('moto', 'biz')])->intersect($com([$no('cilindrada', '125')]));
    expect($tabela([$no('moto', 'biz'), $no('cilindrada', '125')])->json('total_items'))->toBe($e->count())->and($e->count())->toBeGreaterThan(0);

    // tipo (inclui as subcategorias: o produto mora na filha) e busca juntos: o total respeita os dois
    $protetores = Categoria::firstWhere('slug', 'protetores');
    $r = $tabela([$protetores->id], '&search=Biz');
    expect($r->json('total_items'))->toBe(Produto::whereIn('categoria_id', app(CategoriaArvoreService::class)->descendentes([$protetores->id]))->where('title', 'like', '%Biz%')->count());

    // id desconhecido não vira "sem filtro"
    $this->getJson('/api/produtos/table?offset=0&limit=10&categoria_nos[]=999999')->assertUnprocessable();
    expect($this->getJson('/api/produtos/table?offset=0&limit=500')->json('total_items'))->toBe(Produto::count());
});

it('CRUD de nós: moto nova (marca + modelo) grava o nó e aparece nas facetas e nos filtros', function () {
    actingAsAdmin();
    $f = montarDePara();

    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Suzuki', 'status_id' => 1])
        ->assertOk()->assertJsonPath('data.slug', 'suzuki')->assertJsonPath('data.grupo', 'moto')->json('data');
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'GSX 150', 'parent_id' => $marca['id'], 'status_id' => 1])
        ->assertOk()->assertJsonPath('data.parent_id', $marca['id'])->json('data');

    expect($modelo)->toMatchArray(['slug' => 'gsx-150', 'title' => 'GSX 150', 'grupo' => 'moto', 'legado_ref' => null]);

    $p = $f['produtos']['Gravata universal'];
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$modelo['id']]])->assertOk();

    $filtros = collect(facetasJson())->keyBy('slug');
    $gsx = collect($filtros['modelo_moto']['options'])->firstWhere('slug', 'gsx-150');
    expect($gsx['parent_slug'])->toBe('suzuki')->and(collect($filtros['marca_moto']['options'])->pluck('slug')->all())->toContain('suzuki');
    expect(idsDoFiltro(['filtros' => ['modelo_moto' => ['gsx-150']]]))->toBe([$p->id]);
});

it('CRUD de nós: validações (papel, pai, slug único, ano, hex)', function () {
    actingAsAdmin();
    montarDePara();
    $honda = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', 'honda')->firstOrFail();
    $novo = fn (array $d) => $this->postJson('/api/categorias/nos', $d + ['status_id' => 1]);

    $novo(['grupo' => 'pneu', 'title' => 'X'])->assertUnprocessable()->assertJsonValidationErrors(['grupo']);
    $novo(['grupo' => 'moto', 'title' => 'X'])->assertUnprocessable()->assertJsonValidationErrors(['papel']);
    $novo(['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'Sem pai'])->assertUnprocessable()
        ->assertJsonPath('errors.parent_id.0', 'Todo modelo precisa de uma marca (parent_id de uma marca existente).');
    $novo(['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Com pai', 'parent_id' => $honda->id])->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
    $novo(['grupo' => 'moto', 'papel' => 'marca', 'title' => ''])->assertUnprocessable()->assertJsonValidationErrors(['title']);
    $novo(['grupo' => 'moto', 'papel' => 'marca', 'title' => 'HONDA'])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Já existe um item com este nome/endereço neste grupo.');
    $novo(['grupo' => 'ano', 'title' => '2030'])->assertUnprocessable()->assertJsonValidationErrors(['ano_inicio', 'ano_fim']);
    $novo(['grupo' => 'ano', 'title' => '2030 a 2020', 'ano_inicio' => 2030, 'ano_fim' => 2020])->assertUnprocessable()->assertJsonValidationErrors(['ano_fim']);
    // Cor é variante do produto, não grupo da árvore (ADR 0022).
    $novo(['grupo' => 'cor', 'title' => 'Roxo', 'hex' => '#800080'])->assertUnprocessable()->assertJsonValidationErrors(['grupo']);

    $this->postJson('/api/categorias/nos', ['grupo' => 'ano', 'title' => '2025 a 2026', 'ano_inicio' => 2025, 'ano_fim' => 2026, 'status_id' => 1])->assertOk();
    $ano = Categoria::withoutGlobalScope('grupo')->where('grupo', 'ano')->firstWhere('slug', '2025-2026');
    expect($ano->metadata)->toBe(['ano_inicio' => 2025, 'ano_fim' => 2026]);
});

it('CRUD de nós: editar, desativar e apagar (422 com filhos e com N produtos; slug apagado fica reservado)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Kawasaki', 'status_id' => 1])->json('data');
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'Ninja', 'parent_id' => $marca['id'], 'status_id' => 1])->json('data');

    $this->deleteJson("/api/categorias/nos/{$marca['id']}")->assertUnprocessable()->assertJsonPath('message', 'Este item tem 1 item filho. Apague os filhos antes.');

    $p = $f['produtos']['Gravata universal'];
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$modelo['id']]])->assertOk();
    $this->deleteJson("/api/categorias/nos/{$modelo['id']}")->assertUnprocessable()
        ->assertJsonPath('message', 'Este item tem 1 produto. Mova o produto para outro item antes de apagá-lo.');

    // editar: título e desativar (some das facetas, que só listam opção ativa); slug não muda
    $this->putJson("/api/categorias/nos/{$modelo['id']}", ['title' => 'Ninja 400', 'status_id' => 2])->assertOk()
        ->assertJsonPath('data.title', 'Ninja 400')->assertJsonPath('data.slug', 'ninja')->assertJsonPath('data.status_id', 2);
    expect(collect(collect(facetasJson())->keyBy('slug')['modelo_moto']['options'])->pluck('slug')->all())->not->toContain('ninja');

    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => []])->assertOk();
    $this->deleteJson("/api/categorias/nos/{$modelo['id']}")->assertOk();
    $this->deleteJson("/api/categorias/nos/{$marca['id']}")->assertOk();
    expect(Categoria::withoutGlobalScope('grupo')->find($modelo['id']))->toBeNull();
    $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Kawasaki', 'status_id' => 1])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Este endereço já foi usado por um item apagado; escolha outro nome.');

    $this->putJson('/api/categorias/nos/99999', ['title' => 'X', 'status_id' => 1])->assertNotFound();
    $this->deleteJson('/api/categorias/nos/99999')->assertNotFound();
});

it('CRUD de nós: tipo (criar 1º e 2º nível, limite de 2 níveis, slug único, editar, apagar com trava)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $novo = fn (array $d) => $this->postJson('/api/categorias/nos', $d + ['grupo' => 'tipo', 'status_id' => 1]);

    $pai = $novo(['title' => 'Retrovisores'])->assertOk()->assertJsonPath('data.grupo', 'tipo')->assertJsonPath('data.slug', 'retrovisores')->json('data');
    $filho = $novo(['title' => 'Retrovisor esportivo', 'parent_id' => $pai['id']])->assertOk()->assertJsonPath('data.parent_id', $pai['id'])->json('data');
    $novo(['title' => 'Neto', 'parent_id' => $filho['id']])->assertUnprocessable()
        ->assertJsonPath('errors.parent_id.0', 'O tipo pai precisa ser de 1º nível (no máximo 2 níveis).');
    $novo(['title' => 'RETROVISORES'])->assertUnprocessable()->assertJsonValidationErrors(['title']);
    // o tipo novo aparece para os leitores legados (escopo `tipo`)
    expect(Categoria::find($pai['id']))->not->toBeNull();

    $this->putJson("/api/categorias/nos/{$filho['id']}", ['title' => 'Esportivo', 'status_id' => 2])->assertOk()
        ->assertJsonPath('data.title', 'Esportivo')->assertJsonPath('data.slug', 'retrovisor-esportivo')->assertJsonPath('data.status_id', 2);

    $this->deleteJson("/api/categorias/nos/{$pai['id']}")->assertUnprocessable()->assertJsonPath('message', 'Este item tem 1 item filho. Apague os filhos antes.');
    $p = $f['produtos']['Gravata universal'];
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$filho['id']]])->assertOk();
    $this->deleteJson("/api/categorias/nos/{$filho['id']}")->assertUnprocessable()
        ->assertJsonPath('message', 'Esta categoria tem 1 produto. Mova o produto para outra categoria antes de apagá-la.');
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => []])->assertOk();
    $this->deleteJson("/api/categorias/nos/{$filho['id']}")->assertOk();
    $this->deleteJson("/api/categorias/nos/{$pai['id']}")->assertOk();
    expect(Categoria::find($pai['id']))->toBeNull();
});

it('produto sem nenhum vínculo na árvore volta para Universal: navegação e filtro (#94)', function () {
    actingAsAdmin();
    $f = montarDePara();
    finalizarDePara($f);
    $p = $f['produtos']['Capa pers yamaha'];
    $universalEmCapas = fn () => collect(collect($this->getJson('/api/categorias/arvores')->json('data'))->firstWhere('title', 'Capas')['marcas'])
        ->firstWhere('title', 'Universal')['produtos'] ?? 0;
    $antes = $universalEmCapas();
    expect(idsDoFiltro(['filtros' => ['marca_moto' => ['universal']]]))->not->toContain($p->id);

    // Admin tira todos os vínculos: o produto passa a aparecer em Universal, sem gravar nada (é derivado).
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => []])->assertOk();

    expect(DB::table('categoria_produto')->where('produto_id', $p->id)->where('origem', 'manual')->count())->toBe(0)
        ->and($universalEmCapas())->toBe($antes + 1)
        ->and(idsDoFiltro(['filtros' => ['marca_moto' => ['universal']]]))->toContain($p->id);
});
