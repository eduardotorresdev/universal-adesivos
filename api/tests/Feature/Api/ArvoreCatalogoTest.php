<?php

use App\Models\Categoria;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use App\Models\Segmento;
use App\Services\CategoriaArvoreService;
use App\Services\FiltroSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ADR 0022, fase 3a: árvore Tipo > Marca > Modelo, migração pelo de-para (fixtures sintéticas das 23 subcategorias),
// segmento herdado e equivalência do contrato legado (app vc <= 14).

/** @return array<string, array{0:string, 1:bool, 2:array<int, array>}> subcategoria => [pai, ativa, produtos[título, ...marcações]] */
function deParaFixture(): array
{
    $h = 'marca_moto:honda';
    $u = 'marca_moto:universal';
    $y = 'marca_moto:yamaha';
    $m = fn ($s) => "modelo_moto:$s";

    return [
        'ADESIVO PROTETOR BIZ 18/24' => ['Protetores', true, [['Protetor Biz 18/24 a', $h, $m('biz'), 'ano:2018-2022'], ['Protetor Biz 18/24 b', $h, $m('biz'), 'ano:2018-2022']]],
        'ADESIVO PROTETOR BIZ 25/26' => ['Protetores', true, [['Protetor Biz 25/26 hu', $h, $u, $m('biz')], ['Protetor Biz 25/26 h', $h, $m('biz')]]],
        'ADESIVO PROTETOR BIZ 125 4pç até 2017' => ['Protetores', false, [['Protetor Biz 125 4pc oculto', $h, $m('biz'), 'cilindrada:125', 'ano:ate-2017']]],
        'ADESIVO PROTETOR BIZ 125 09/10' => ['Protetores', true, [['Protetor Biz 125 09/10', $h, $m('biz'), 'cilindrada:125', 'ano:2009-2010']]],
        'ADESIVO PROTETOR BIZ 100/125 2pç até 2017' => ['Protetores', false, [['Protetor Biz 100/125 oculto', $h, $m('biz'), 'cilindrada:125', 'ano:ate-2017']]],
        'ADESIVO PROT. POP 110i' => ['Protetores', true, [['Protetor Pop universal', $u, $m('pop')], ['Protetor Pop honda', $h, $m('pop')]]],
        'ADESIVO PROTETOR BIZ 100 2007' => ['Protetores', false, [['Protetor Biz 100 2007 oculto', $h, $m('biz'), 'cilindrada:100', 'ano:ate-2007']]],
        'ADESIVO PROTETOR BIZ 125 2008' => ['Protetores', false, [['Protetor Biz 125 2008 oculto', $h, $m('biz'), 'cilindrada:125', 'ano:2008']]],
        'ADESIVO PROT. TANK MOD. GRAVATA' => ['Kit tank', true, [['Gravata universal', $u], ['Gravata fan titan', $h, $m('fan'), $m('titan'), 'cilindrada:150'], ['Gravata cg', $h, $m('cg'), 'cilindrada:125']]],
        'ADESIVO PROT. TANK G 160/CBR 250' => ['Kit tank', true, [['Tank G160 CBR250 a', $h, $m('cb-twister'), $m('titan'), 'cilindrada:160', 'cilindrada:250'], ['Tank G160 CBR250 b', $h, $m('cb-twister'), $m('titan'), 'cilindrada:250']]],
        'ADESIVO PROT. TANK BROS 160/XRE 190' => ['Kit tank', true, [['Tank Bros Xre', $h, $m('bros'), $m('xre'), 'cilindrada:160', 'cilindrada:190']]],
        'ADESIVO PROT. TANK CB250/TWIST PERS.' => ['Kit tank', true, [['Tank Twister pers', $h, $m('cb-twister'), 'cilindrada:250']]],
        'ADESIVO PROT. TANK BROS 150' => ['Kit tank', true, [['Tank Bros 150', $h, $m('bros'), 'cilindrada:150']]],
        'ADESIVO PROT. TANK TITAN 150' => ['Kit tank', true, [['Tank Titan 150', $h, $m('titan'), 'cilindrada:150']]],
        'CAPA BANCO MOD ORIGINAL' => ['Capas', true, [['Capa original biz', $h, $m('biz'), 'cilindrada:125'], ['Capa original lander', $y, $m('lander')], ['Capa original universal', $u], ['Capa original fan titan', $h, $m('fan'), $m('titan')]]],
        'CAPA DE BANCO PERSONALIZADA' => ['Capas', true, [['Capa pers honda', $h], ['Capa pers yamaha', $y], ['Capa pers bros titan', $h, $m('bros'), $m('titan')]]],
        'CAPA BANCO BEJE' => ['Capas', false, [['Capa beje oculta', $h, $m('bros'), 'cor:bege']]],
        'CAPA BANCO VERMELHA' => ['Capas', false, [['Capa vermelha oculta', $h, $m('pop'), 'cor:vermelho']]],
        'ADESIVOS DIVERSOS' => ['Adesivos', true, [['Adesivo diverso universal', $u], ['Adesivo diverso biz', $h, $m('biz')]]],
        'CARTEIRA P/ DOCUMENTOS' => ['Porta documentos', true, [['Carteira universal', $u], ['Carteira yamaha', $y], ['Carteira honda bros', $h, $m('bros'), 'cilindrada:160']]],
        'ADESIVOS DE RODA' => ['Rodas', true, [['Roda universal', $u], ['Roda twister', $h, $m('cb-twister'), 'cilindrada:300']]],
        'PRODUTOS VARIADOS' => ['Utilitários', true, [['Variado universal', $u], ['Variado universal twister', $u, $m('cb-twister')], ['Variado biz pop', $h, $m('biz'), $m('pop')], ['Variado yamaha fazer', $y, $m('fazer')]]],
        'COLETE INFANTIL' => ['Vestuário', true, [['Colete infantil', $u], ['Colete infantil exclusivo', $u]]],
    ];
}

/** Cria o de-para inteiro: taxonomia de prod (FiltroSyncService), 8 tipos + Guidão + Faixas, 23 subcategorias e produtos. */
function montarDePara(): array
{
    seedCatalogStatus();
    app(FiltroSyncService::class)->syncDefaults();
    $opcao = FiltroOpcao::query()->with('Filtro')->get()->keyBy(fn ($o) => $o->Filtro->slug.':'.$o->slug);
    $pais = [];
    $produtos = [];
    foreach (['Protetores', 'Kit tank', 'Capas', 'Adesivos', 'Porta documentos', 'Rodas', 'Utilitários', 'Vestuário', 'Guidão', 'KIT FAIXAS ADESIVAS'] as $i => $titulo) {
        $pais[$titulo] = createTipo(Str::slug($titulo), $titulo, null, ['ordem' => $i]);
    }
    $novo = function (string $titulo, array $marcas, $categoria, int $status = 1) use ($opcao, &$produtos) {
        $p = Produto::create(['title' => $titulo, 'status_id' => $status, 'categoria_id' => $categoria->id]);
        $p->FiltroOpcoes()->sync(array_map(fn ($s) => $opcao[$s]->id, $marcas));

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
    // o deploy (FiltroSyncService) já espelhou os filtros nos nós
    app(CategoriaArvoreService::class)->sincronizarEspelho();

    return compact('pais', 'produtos', 'segmento3', 'segmentoB');
}

/** Foto do estado que a migração pode (ou não) mexer. */
function estadoCatalogo(): array
{
    return [
        'produtos' => DB::table('produtos')->orderBy('id')->get(['id', 'categoria_id', 'status_id'])->map(fn ($r) => (array) $r)->all(),
        'cats' => DB::table('categorias')->where('grupo', 'tipo')->orderBy('id')->get(['id', 'status_id', 'parent_id', 'deleted_at'])->map(fn ($r) => (array) $r)->all(),
        'filtros' => DB::table('produto_filtro_opcoes')->orderBy('produto_id')->orderBy('filtro_opcao_id')->get()->map(fn ($r) => (array) $r)->all(),
        'segmentos' => DB::table('produto_segmento')->orderBy('produto_id')->get(['produto_id', 'segmento_id'])->map(fn ($r) => (array) $r)->all(),
    ];
}

function filtrosJson(): array
{
    return test()->getJson('/api/filtros')->assertOk()->json('data');
}

/** Tira do JSON de /api/filtros o que a migração cria/troca de propósito (CBR 250, ano 2024; 2018-2022 some quando só os Biz 18/24 o tinham). */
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

function idsDoFiltro(array $query): array
{
    return collect(test()->getJson('/api/produtos?per_page=100&'.http_build_query($query))->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
}

it('dry-run imprime plano e contagens e não escreve nada', function () {
    montarDePara();
    $antes = estadoCatalogo();
    $opcoes = FiltroOpcao::count();

    $this->artisan('catalogo:migrar-arvore --dry-run')
        ->expectsOutputToContain('DRY-RUN')
        ->expectsOutputToContain('produtos_em_subcategorias')
        ->expectsOutputToContain('cria modelo Honda > CBR 250')
        ->expectsOutputToContain('Dry-run concluído e verificado')
        ->assertSuccessful();

    expect(estadoCatalogo())->toBe($antes)->and(FiltroOpcao::count())->toBe($opcoes);
});

it('escrever de verdade exige --force', function () {
    montarDePara();

    $this->artisan('catalogo:migrar-arvore')->assertFailed();
});

it('--force só espelha: nenhuma subcategoria é desativada e nenhum produto muda de categoria; --finalizar move e desativa sem apagar', function () {
    $f = montarDePara();
    $antes = estadoCatalogo();
    $visiveisAntes = Produto::vivo()->pluck('produtos.id')->sort()->values()->all();

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

    expect(estadoCatalogo()['produtos'])->toBe($antes['produtos'])->and(estadoCatalogo()['cats'])->toBe($antes['cats'])
        ->and(estadoCatalogo()['segmentos'])->toBe($antes['segmentos'])
        ->and(app(CategoriaArvoreService::class)->estado(CategoriaArvoreService::ESTADO_MIGRADA))->toBeTrue()
        ->and(DB::table('categoria_produto')->where('origem', 'legado')->count())->toBe(0);
    $this->artisan('catalogo:migrar-arvore --finalizar --dry-run')->assertSuccessful();
    expect(estadoCatalogo()['produtos'])->toBe($antes['produtos']);

    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    $subs = Categoria::whereNotNull('parent_id')->get();
    expect($subs)->toHaveCount(23)->and($subs->every(fn ($c) => $c->status_id == 2 && $c->deleted_at === null))->toBeTrue();
    expect(Produto::count())->toBe(count($antes['produtos']))->and(Categoria::withTrashed()->whereNotNull('parent_id')->count())->toBe(23);
    expect(Produto::vivo()->pluck('produtos.id')->sort()->values()->all())->toBe($visiveisAntes);
    expect($f['produtos']['Protetor Biz 18/24 a']->fresh()->categoria_id)->toBe($f['pais']['Protetores']->id)
        ->and($f['produtos']['Protetor Biz 125 4pc oculto']->fresh()->categoria_id)->toBe(Categoria::firstWhere('slug', 'adesivo-protetor-biz-125-4pc-ate-2017')->id)
        ->and(Produto::vivo()->find($f['produtos']['Capa beje oculta']->id))->toBeNull();
    expect($f['produtos']['Guidão universal']->fresh()->categoria_id)->toBe($f['pais']['Guidão']->id);
});

it('--finalizar exige a migração aplicada', function () {
    montarDePara();

    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertFailed();
});

it('cria CBR 250 e o ano 2018 a 2024, troca o ano dos Biz 18/24 e dá a CBR 250 aos tanks G160', function () {
    $f = montarDePara();

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

    $opcao = FiltroOpcao::query()->with('Filtro')->get()->keyBy(fn ($o) => $o->Filtro->slug.':'.$o->slug);
    expect($opcao['modelo_moto:cbr-250']->label)->toBe('CBR 250')
        ->and($opcao['modelo_moto:cbr-250']->parent_id)->toBe($opcao['marca_moto:honda']->id)
        ->and([$opcao['ano:2018-2024']->ano_inicio, $opcao['ano:2018-2024']->ano_fim])->toBe([2018, 2024]);
    $slugs = fn ($t) => $f['produtos'][$t]->FiltroOpcoes()->with('Filtro')->get()->map(fn ($o) => $o->Filtro->slug.':'.$o->slug)->all();
    expect($slugs('Protetor Biz 18/24 a'))->toContain('ano:2018-2024')->not->toContain('ano:2018-2022')
        ->and($slugs('Tank G160 CBR250 a'))->toContain('modelo_moto:cbr-250', 'modelo_moto:cb-twister', 'modelo_moto:titan')
        ->and($slugs('Tank Bros 150'))->not->toContain('modelo_moto:cbr-250');
});

it('contrato legado: /api/filtros e os resultados por filtro ficam iguais antes e depois (exceto CBR 250 e o ano trocado)', function () {
    montarDePara();
    $filtrosAntes = filtrosJson();
    $consultas = [
        ['filtros' => ['tipo_produto' => ['protetores']]], ['filtros' => ['tipo_produto' => ['kit-tank']]], ['filtros' => ['tipo_produto' => ['capas']]],
        ['filtros' => ['tipo_produto' => ['vestuario']]], ['filtros' => ['tipo_produto' => ['guidao']]], ['filtros' => ['tipo_produto' => ['rodas']]],
        ['filtros' => ['modelo_moto' => ['biz']]], ['filtros' => ['modelo_moto' => ['titan', 'fan']]], ['filtros' => ['marca_moto' => ['universal']]],
        ['filtros' => ['marca_moto' => ['yamaha']]], ['filtros' => ['cilindrada' => ['125']]], ['filtros' => ['cilindrada' => ['160', '250']]],
        ['filtros' => ['ano' => ['2009-2010']]], ['filtros' => ['ano' => ['ate-2017']]], ['filtros' => ['modelo_moto' => ['pop'], 'marca_moto' => ['universal']]],
        ['categoria_slug' => 'protetores'], ['filtros' => ['tipo_produto' => ['protetores'], 'modelo_moto' => ['biz']]],
    ];
    $resultadoAntes = array_map('idsDoFiltro', $consultas);

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $depoisForce = array_map('idsDoFiltro', $consultas);
    expect($depoisForce)->toBe($resultadoAntes);
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    expect(array_map('idsDoFiltro', $consultas))->toBe($resultadoAntes);
    expect(semOQueMuda(filtrosJson()))->toBe(semOQueMuda($filtrosAntes));
    // a delta é só a esperada: ano novo e CBR 250 aparecem; os Biz 18/24 continuam achados por "2018 a 2022" (interseção)
    $depois = collect(filtrosJson())->keyBy('slug');
    expect(collect($depois['ano']['options'])->pluck('slug')->all())->toContain('2018-2024')
        ->and(collect($depois['modelo_moto']['options'])->pluck('slug')->all())->toContain('cbr-250');
    expect(idsDoFiltro(['filtros' => ['ano' => ['2018-2022']]]))->not->toBeEmpty();
});

it('a subcategoria antiga segue achável por categoria_slug (vínculo legado) e o produto devolve o tipo-pai', function () {
    $f = montarDePara();
    $antes = idsDoFiltro(['categoria_slug' => 'adesivo-protetor-biz-1824']);

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    expect($antes)->toHaveCount(2)->and(idsDoFiltro(['categoria_slug' => 'adesivo-protetor-biz-1824']))->toBe($antes);
    $this->getJson('/api/produtos/'.$f['produtos']['Protetor Biz 18/24 a']->id)->assertOk()->assertJsonPath('data.categoria.slug', 'protetores');
});

it('é idempotente: repetir --force e --finalizar não muda nada e termina em sucesso', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
    $primeira = estadoCatalogo();
    $nos = Categoria::withoutGlobalScope('grupo')->count();
    $links = DB::table('categoria_produto')->count();

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    expect(estadoCatalogo())->toBe($primeira)->and(Categoria::withoutGlobalScope('grupo')->count())->toBe($nos)
        ->and(DB::table('categoria_produto')->count())->toBe($links);
});

it('rollback: --finalizar --rollback devolve produtos e subcategorias; --rollback desativa as opções novas (não apaga)', function () {
    montarDePara();
    $antes = estadoCatalogo();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $aposForce = estadoCatalogo();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

    // não dá para desfazer a migração com o finalizar aplicado
    $this->artisan('catalogo:migrar-arvore --rollback --force')->assertFailed();
    $this->artisan('catalogo:migrar-arvore --finalizar --rollback --force')->assertSuccessful();
    expect(estadoCatalogo())->toBe($aposForce);

    $this->artisan('catalogo:migrar-arvore --rollback --force')->assertSuccessful();

    $depois = estadoCatalogo();
    $semNovas = fn ($filtros) => array_values(array_filter($filtros, fn ($l) => ! in_array($l['filtro_opcao_id'], FiltroOpcao::whereIn('slug', ['cbr-250', '2018-2024'])->pluck('id')->all())));
    expect($depois['produtos'])->toBe($antes['produtos'])->and($depois['cats'])->toBe($antes['cats'])
        ->and($semNovas($depois['filtros']))->toBe($antes['filtros'])->and($depois['segmentos'])->toBe($antes['segmentos']);
    expect(FiltroOpcao::whereIn('slug', ['cbr-250', '2018-2024'])->where('is_active', true)->count())->toBe(0)
        ->and(FiltroOpcao::whereIn('slug', ['cbr-250', '2018-2024'])->count())->toBe(2)
        ->and(app(CategoriaArvoreService::class)->estado(CategoriaArvoreService::ESTADO_MIGRADA))->toBeFalse();
});

it('navegação Tipo > Marca > Modelo deriva das marcações, com as regras do de-para', function () {
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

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
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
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
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    expect($ver())->toBe([]);

    $this->actingAs($membro, 'sanctum');
    expect($ver())->toBe($titulos);
    $nos = collect($this->actingAs(createAdminUser(), 'sanctum')->getJson('/api/categorias/nos?grupo=tipo')->assertOk()->json('data'))->keyBy('title');
    expect($nos['KIT FAIXAS ADESIVAS']['visibilidade'])->toMatchArray(['produtos' => 7, 'exclusivos' => 7, 'visivel_para_visitante' => false])
        ->and($nos['KIT FAIXAS ADESIVAS']['visibilidade']['motivo'])->toBe('7 produtos, todos exclusivos de Faixas');
});

it('o produto exclusivo de subcategoria continua exclusivo depois de ir para o pai', function () {
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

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

it('PUT /api/produtos/{id}/categorias liga nós e grava também o filtro legado (dual-write)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $produto = $f['produtos']['Gravata universal'];
    $titan = Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', 'titan')->firstOrFail();

    $this->putJson("/api/produtos/{$produto->id}/categorias", ['categoria_ids' => [$titan->id]])->assertOk();

    $legado = $produto->FiltroOpcoes()->with('Filtro')->get()->map(fn ($o) => $o->Filtro->slug.':'.$o->slug)->all();
    expect($legado)->toContain('modelo_moto:titan', 'marca_moto:honda')
        ->and(idsDoFiltro(['filtros' => ['modelo_moto' => ['titan']]]))->toContain($produto->id);
    $this->getJson("/api/produtos/{$produto->id}/categorias")->assertOk()->assertJsonPath('categoria_ids.0', fn ($id) => $id > 0);

    $this->putJson("/api/produtos/{$produto->id}/categorias", ['categoria_ids' => []])->assertOk();
    expect($produto->FiltroOpcoes()->count())->toBe(0);
});

it('o espelho dos filtros nos nós é idempotente e não vaza para os leitores do tipo', function () {
    montarDePara();
    $svc = app(CategoriaArvoreService::class);
    $nosAntes = Categoria::withoutGlobalScope('grupo')->count();

    $segunda = $svc->sincronizarEspelho();

    expect($segunda)->toBe(['nos_criados' => 0, 'vinculos_criados' => 0, 'vinculos_removidos' => 0])
        ->and(Categoria::withoutGlobalScope('grupo')->count())->toBe($nosAntes)
        ->and(Categoria::where('grupo', '!=', 'tipo')->count())->toBe(0);
    expect(Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->whereNull('parent_id')->pluck('slug')->sort()->values()->all())->toBe(['honda', 'universal', 'yamaha']);
});

function estadoDoProduto(int $id): array
{
    return [
        'categoria_produto' => DB::table('categoria_produto')->where('produto_id', $id)->orderBy('categoria_id')->get(['categoria_id', 'origem'])->map(fn ($r) => (array) $r)->all(),
        'filtros' => DB::table('produto_filtro_opcoes')->where('produto_id', $id)->orderBy('filtro_opcao_id')->pluck('filtro_opcao_id')->all(),
        'segmentos' => DB::table('produto_segmento')->where('produto_id', $id)->orderBy('segmento_id')->get(['segmento_id', 'origem'])->map(fn ($r) => (array) $r)->all(),
    ];
}

it('GET produtos/{id}/categorias não devolve o vínculo legado (subcategoria de origem)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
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
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();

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

it('CRUD de nós: moto nova (marca + modelo) grava o nó e o filtro legado e aparece em /api/filtros e nos filtros', function () {
    actingAsAdmin();
    $f = montarDePara();

    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Suzuki', 'status_id' => 1])
        ->assertOk()->assertJsonPath('data.slug', 'suzuki')->assertJsonPath('data.grupo', 'moto')->json('data');
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'GSX 150', 'parent_id' => $marca['id'], 'status_id' => 1])
        ->assertOk()->assertJsonPath('data.parent_id', $marca['id'])->json('data');

    $opcao = FiltroOpcao::with('Filtro', 'Parent')->where('slug', 'gsx-150')->firstOrFail();
    expect($opcao->Filtro->slug)->toBe('modelo_moto')->and($opcao->Parent->slug)->toBe('suzuki')->and($opcao->label)->toBe('GSX 150')
        ->and($modelo['legado_ref'])->toBe('filtro_opcao:'.$opcao->id);

    $p = $f['produtos']['Gravata universal'];
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$modelo['id']]])->assertOk();

    $filtros = collect(filtrosJson())->keyBy('slug');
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
    $novo(['grupo' => 'cor', 'title' => 'Roxo', 'hex' => 'roxo'])->assertUnprocessable()->assertJsonValidationErrors(['hex']);

    $this->postJson('/api/categorias/nos', ['grupo' => 'ano', 'title' => '2025 a 2026', 'ano_inicio' => 2025, 'ano_fim' => 2026, 'status_id' => 1])->assertOk();
    $this->postJson('/api/categorias/nos', ['grupo' => 'cor', 'title' => 'Roxo', 'hex' => '#800080', 'status_id' => 1])->assertOk()->assertJsonPath('data.metadata.hex', '#800080');
    $ano = FiltroOpcao::firstWhere('slug', '2025-2026');
    expect([$ano->ano_inicio, $ano->ano_fim])->toBe([2025, 2026])->and(FiltroOpcao::firstWhere('slug', 'roxo')->metadata)->toBe(['hex' => '#800080']);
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

    // editar: título e desativar (some de /api/filtros, que só lista opção ativa); slug não muda
    $this->putJson("/api/categorias/nos/{$modelo['id']}", ['title' => 'Ninja 400', 'status_id' => 2])->assertOk()
        ->assertJsonPath('data.title', 'Ninja 400')->assertJsonPath('data.slug', 'ninja')->assertJsonPath('data.status_id', 2);
    expect(FiltroOpcao::firstWhere('slug', 'ninja')->is_active)->toBeFalse()
        ->and(collect(collect(filtrosJson())->keyBy('slug')['modelo_moto']['options'])->pluck('slug')->all())->not->toContain('ninja');

    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => []])->assertOk();
    $this->deleteJson("/api/categorias/nos/{$modelo['id']}")->assertOk();
    $this->deleteJson("/api/categorias/nos/{$marca['id']}")->assertOk();
    expect(Categoria::withoutGlobalScope('grupo')->find($modelo['id']))->toBeNull()->and(FiltroOpcao::firstWhere('slug', 'ninja'))->not->toBeNull();
    $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Kawasaki', 'status_id' => 1])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Este endereço já foi usado por um item apagado ou desativado; escolha outro nome.');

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

it('rollback (e o dry-run dele) lista os produtos que ganharam segmento herdado depois da migração', function () {
    actingAsAdmin();
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
    $this->postJson("/api/segmentos/{$f['segmentoB']->id}/categorias", ['categoria_id' => $f['pais']['Protetores']->id])->assertOk();

    $this->artisan('catalogo:migrar-arvore --finalizar --rollback --dry-run')
        ->expectsOutputToContain('NÃO os desfaz')
        ->expectsOutputToContain('produto #'.$f['produtos']['Protetor Biz 18/24 a']->id.' "Protetor Biz 18/24 a" -> segmento "Clube"')
        ->assertSuccessful();
    // dry-run não reverteu nada
    expect($f['produtos']['Protetor Biz 18/24 a']->fresh()->categoria_id)->toBe($f['pais']['Protetores']->id);

    $this->artisan('catalogo:migrar-arvore --finalizar --rollback --force')->expectsOutputToContain('NÃO os desfaz')->assertSuccessful();
    // o segmento herdado segue (gate por produto): produto continua exclusivo
    expect(DB::table('produto_segmento')->where('produto_id', $f['produtos']['Protetor Biz 18/24 a']->id)->where('segmento_id', $f['segmentoB']->id)->exists())->toBeTrue();
});

it('N1: migrar, rollback e migrar de novo deixa CBR 250 e 2018 a 2024 ativos e visíveis em /api/filtros', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --rollback --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();

    expect(FiltroOpcao::whereIn('slug', ['cbr-250', '2018-2024'])->where('is_active', true)->count())->toBe(2);
    $filtros = collect(filtrosJson())->keyBy('slug');
    expect(collect($filtros['ano']['options'])->pluck('slug')->all())->toContain('2018-2024')
        ->and(collect($filtros['modelo_moto']['options'])->pluck('slug')->all())->toContain('cbr-250');
});

it('N3: a verificação do passo 1 falha se um produto muda para a subcategoria irmã (mutação M4)', function () {
    $f = montarDePara();
    $biz = Categoria::where('slug', 'adesivo-protetor-biz-1824')->firstOrFail();
    $irma = Categoria::where('slug', 'adesivo-protetor-biz-2526')->firstOrFail();
    expect($irma->parent_id)->toBe($biz->parent_id);
    $antes = estadoCatalogo();
    $mutou = false;
    DB::listen(function ($q) use (&$mutou, $biz, $irma) {
        if (! $mutou && str_contains($q->sql, 'catalogo_estado') && str_starts_with($q->sql, 'insert')) {
            $mutou = true;
            DB::table('produtos')->where('categoria_id', $biz->id)->update(['categoria_id' => $irma->id]);
        }
    });

    $this->artisan('catalogo:migrar-arvore --force')->assertFailed();

    expect($mutou)->toBeTrue()->and(estadoCatalogo())->toBe($antes);
});

it('N3: a verificação do --finalizar exige o pai_id registrado como destino', function () {
    montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $biz = Categoria::where('slug', 'adesivo-protetor-biz-1824')->firstOrFail();
    $irma = Categoria::where('slug', 'adesivo-protetor-biz-2526')->firstOrFail();
    $antes = estadoCatalogo();
    $mutou = false;
    DB::listen(function ($q) use (&$mutou, $biz, $irma) {
        if (! $mutou && str_contains($q->sql, 'catalogo_estado') && str_starts_with($q->sql, 'insert')) {
            $mutou = true;
            DB::table('produtos')->where('categoria_id', $biz->parent_id)->where('title', 'Protetor Biz 18/24 a')->update(['categoria_id' => $irma->id]);
        }
    });

    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertFailed();

    expect($mutou)->toBeTrue()->and(estadoCatalogo())->toBe($antes);
});

it('o dry-run avisa que o --force vai falhar com subcategoria fora do de-para', function () {
    $f = montarDePara();
    createTipo('fora-do-depara', 'FORA DO DEPARA', $f['pais']['Capas']);

    $this->artisan('catalogo:migrar-arvore --dry-run')->expectsOutputToContain('o --force vai FALHAR')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --force')->assertFailed();
});
