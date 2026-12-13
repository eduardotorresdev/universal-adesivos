<?php

use App\Models\Categoria;
use App\Models\PedidoProduto;
use App\Support\Variacoes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ADR 0022: cor é variante, não categoria. Faceta e filtro de cor vêm de `produtos.variantes`; produto com uma variante
// só não tem seletor e o pedido leva a variante; a migration converte a cor da árvore em variante.

function opcoesDeCor(array $facetas): array
{
    return collect($facetas)->firstWhere('slug', 'cor')['options'];
}

it('faceta cor: mesmo formato (color_swatch, metadata.hex, slug do nome), uma opção por cor e bicolor nas duas', function () {
    comCores(createCatalogProduto('Flor Preto'), ['Preto', '#111111']);
    comCores(createCatalogProduto('Flor preto (grafia)'), ['preto ', '#222222']);
    comCores(createCatalogProduto('Titan Branco/Vermelho'), ['Branco/Vermelho', '#ffffff']);
    comCores(createCatalogProduto('Faixa Vermelha'), ['Vermelho', '#d92828'], ['Azul', null]);

    $facetas = $this->getJson('/api/categorias/facetas')->assertOk()->json('data');
    $cor = collect($facetas)->firstWhere('slug', 'cor');

    expect($cor['render_type'])->toBe('color_swatch')
        ->and($cor['tipo'])->toBe('visual')
        ->and(collect($cor['options'])->pluck('slug')->all())->toBe(['azul', 'branco', 'preto', 'vermelho'])
        ->and(collect($cor['options'])->firstWhere('slug', 'preto'))->toMatchArray([
            'slug' => 'preto', 'label' => 'Preto', 'value' => 'preto', 'parent_slug' => null,
            'ano_inicio' => null, 'ano_fim' => null, 'metadata' => ['hex' => '#111111'], 'children' => [],
        ])
        // hex de variante de cor única prevalece sobre o da bicolor; a 2ª cor da bicolor não tem hex próprio
        ->and(collect($cor['options'])->firstWhere('slug', 'vermelho')['metadata'])->toBe(['hex' => '#d92828'])
        ->and(collect($cor['options'])->firstWhere('slug', 'branco')['metadata'])->toBe(['hex' => '#ffffff'])
        ->and(collect($cor['options'])->firstWhere('slug', 'azul')['metadata'])->toBeNull()
        ->and(collect($cor['options'])->firstWhere('slug', 'preto')['id'])->toBeLessThan(0);

    // alias do app vc≤15: o mesmo JSON
    expect($this->getJson('/api/filtros')->assertOk()->json('data'))->toBe($facetas);
});

it('faceta cor esconde a cor que só existe em produto exclusivo ou inativo (admin com include_disabled vê todas)', function () {
    comCores(createCatalogProduto('Capa Preta'), 'Preto');
    $exclusivo = comCores(createCatalogProduto('Capa Dourada'), 'Dourado');
    createSegmento()->produtos()->attach($exclusivo->id);
    comCores(createCatalogProduto('Capa Rosa'), 'Rosa')->update(['status_id' => 2]);

    expect(collect(opcoesDeCor($this->getJson('/api/categorias/facetas')->json('data')))->pluck('slug')->all())->toBe(['preto']);

    actingAsAdmin();
    expect(collect(opcoesDeCor($this->getJson('/api/categorias/facetas?include_disabled=1')->json('data')))->pluck('slug')->all())
        ->toBe(['dourado', 'preto', 'rosa']);
});

it('filtro por cor: bicolor casa as duas cores, OU dentro da faceta, E com as outras; contagens com a mesma regra', function () {
    $tema = createOpcao('tema', 'chamas', 'Chamas');
    $preto = comCores(createCatalogProduto('Flor Preto', [$tema->id]), 'Preto');
    $bicolor = comCores(createCatalogProduto('Titan Branco/Preto'), 'Branco/Preto');
    $branco = comCores(createCatalogProduto('Borboleta Branco', [$tema->id]), 'Branco');
    createCatalogProduto('Sem cor');

    $ids = fn (string $q) => collect($this->getJson("/api/produtos?$q")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids('filtros[cor][]=preto'))->toBe([$preto->id, $bicolor->id])
        ->and($ids('filtros[cor][]=branco'))->toBe([$bicolor->id, $branco->id])
        ->and($ids('filtros[cor][]=preto&filtros[cor][]=branco'))->toBe([$preto->id, $bicolor->id, $branco->id])
        ->and($ids('filtros[cor][]=preto&filtros[tema][]=chamas'))->toBe([$preto->id]);

    $r = $this->getJson('/api/categorias/contagens?filtros[tema][]=chamas&filtros[cor][]=branco')->assertOk();
    $cores = collect($r->json('data.filtros'))->firstWhere('slug', 'cor')['options'];
    expect($r->json('data.total'))->toBe(1)
        ->and($r->json('data.produtos.0.id'))->toBe($branco->id)
        ->and(collect($cores)->keyBy('slug')->map(fn ($o) => [$o['total'], $o['selected']])->all())
        ->toBe(['branco' => [1, true], 'preto' => [1, false]]);

    // alias do app vc≤15
    expect($this->getJson('/api/filtros/previews?filtros[tema][]=chamas&filtros[cor][]=branco')->json())->toBe($r->json());
});

it('cor inexistente é 422; cor só de produto inativo existe (200, vazio)', function () {
    comCores(createCatalogProduto('Inativo'), 'Verde')->update(['status_id' => 2]);

    $this->getJson('/api/produtos?filtros[cor][]=verde')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/produtos?filtros[cor][]=roxo')->assertUnprocessable()->assertJsonValidationErrors(['filtros.cor']);
    $this->getJson('/api/categorias/contagens?filtros[cor][]=roxo')->assertUnprocessable()->assertJsonValidationErrors(['filtros.cor']);
});

it('CMS: cor não é mais grupo da árvore', function () {
    actingAsAdmin();

    expect(Categoria::GRUPOS)->not->toContain('cor');
    $this->postJson('/api/categorias/nos', ['grupo' => 'cor', 'title' => 'Roxo', 'hex' => '#800080', 'status_id' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors(['grupo']);
    $this->getJson('/api/categorias/nos?grupo=cor')->assertUnprocessable();
});

// ------------------------------------------------------------------ variante única: sem seletor, o pedido leva a variante

it('variante única não gera grupo (sem seletor) e o pedido sem detalhamento leva a variante', function () {
    seedOrderStatuses();
    $catalogo = makeCatalogProduct();
    $variantes = Variacoes::limparVariantes([['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]]);
    $catalogo['produto']->update(['variantes' => $variantes, 'variacoes' => Variacoes::gruposLegados($variantes) ?: null]);

    expect(Variacoes::gruposLegados($variantes))->toBe([])
        ->and($this->getJson("/api/produtos/{$catalogo['produto']->id}")->json('data.variacoes'))->toBeNull();

    $payload = cartPayload($catalogo['produto'], $catalogo['quantidades']->first(), ['quantidade' => 3]);
    $this->postJson('/api/pedidos', ['nome' => 'Cliente', 'telefone' => '11999990000', 'produtos' => [$payload]])->assertSuccessful();

    $linha = PedidoProduto::where('original_id', $catalogo['produto']->id)->firstOrFail();
    expect($linha->quantidade)->toBe(3)
        ->and($linha->variacoes)->toBe([['opcoes' => ['Preto'], 'quantidade' => 3, 'variante' => ['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]]])
        ->and($linha->variacoes_resumo)->toBe('3× Preto');
});

it('variante única: o app já distribuído que manda a "Opção" de 1 valor não vira item desatualizado', function () {
    seedOrderStatuses();
    $catalogo = makeCatalogProduct();
    $catalogo['produto']->update(['variantes' => [['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]], 'variacoes' => null]);

    $payload = cartPayload($catalogo['produto'], $catalogo['quantidades']->first(), ['quantidade' => 2]);
    $payload['variacoes'] = [['opcoes' => ['Preto'], 'quantidade' => 2]];
    $this->postJson('/api/pedidos', ['nome' => 'Cliente', 'telefone' => '11999990000', 'produtos' => [$payload]])->assertSuccessful();

    expect(PedidoProduto::where('original_id', $catalogo['produto']->id)->firstOrFail()->variacoes)
        ->toBe([['opcoes' => ['Preto'], 'quantidade' => 2, 'variante' => ['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]]]);
});

it('variante única: item incluído pelo admin no pedido também leva a variante', function () {
    seedOrderStatuses();
    actingAsAdmin();
    $catalogo = makeCatalogProduct(['foto' => true]);
    $catalogo['produto']->update(['variantes' => [['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]]]);
    $pedido = \App\Models\Pedido::create(['nome' => 'Teste', 'status_id' => 3]);

    $this->postJson("/api/pedidos/{$pedido->id}/produtos", [
        'produto_id' => $catalogo['produto']->id, 'quantidade' => 2, 'quantidade_produto_id' => $catalogo['quantidades']->first()->id,
    ])->assertOk();

    expect(PedidoProduto::where('pedido_id', $pedido->id)->firstOrFail()->variacoes)
        ->toBe([['opcoes' => ['Preto'], 'quantidade' => 2, 'variante' => ['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]]]);
});

// ------------------------------------------------------------------ migration: cor da árvore vira variante

function migrationCorVariante(): object
{
    return require database_path('migrations/2026_12_13_000002_cor_da_arvore_vira_variante.php');
}

/** Nó do grupo `cor` como em prod antes da migration (o grupo saiu do código; insert direto). */
function noDeCorLegado(string $title, ?string $hex, int $ordem): int
{
    seedCatalogStatus();

    return DB::table('categorias')->insertGetId(['grupo' => 'cor', 'title' => $title, 'slug' => Str::slug($title), 'status_id' => 1, 'ordem' => $ordem,
        'metadata' => $hex ? json_encode(['hex' => $hex]) : null, 'created_at' => now(), 'updated_at' => now()]);
}

function marcarCor(int $produtoId, int ...$nos): void
{
    foreach ($nos as $no) {
        DB::table('categoria_produto')->insert(['categoria_id' => $no, 'produto_id' => $produtoId, 'origem' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }
}

it('migration: 1 cor vira 1 variante; bicolor vira 1 variante "A/B" que aparece nas duas; quem já tem variante não duplica', function () {
    $branco = noDeCorLegado('Branco', '#FFFFFF', 1);
    $preto = noDeCorLegado('Preto', '#111111', 2);
    $semHex = noDeCorLegado('Bege', null, 3);
    $tema = createOpcao('tema', 'chamas', 'Chamas');

    $flor = createCatalogProduto('Flor Preto', [$tema->id]);
    $titan = createCatalogProduto('Titan Branco/Pto');
    $bege = createCatalogProduto('Capa Bege');
    $jaTem = comCores(createCatalogProduto('Faixa'), ['Azul', '#2367d1']);
    $apagado = createCatalogProduto('Apagado Preto');
    marcarCor($flor->id, $preto);
    marcarCor($titan->id, $preto, $branco);
    marcarCor($bege->id, $semHex);
    marcarCor($jaTem->id, $preto);
    marcarCor($apagado->id, $preto);
    $apagado->delete();

    migrationCorVariante()->up();

    $variantes = fn ($p) => DB::table('produtos')->where('id', $p->id)->value('variantes');
    expect(json_decode($variantes($flor), true))->toBe([['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]])
        ->and(json_decode($variantes($titan), true))->toBe([['versao' => null, 'cor' => ['nome' => 'Branco/Preto', 'hex' => '#ffffff']]])
        ->and(json_decode($variantes($bege), true))->toBe([['versao' => null, 'cor' => ['nome' => 'Bege', 'hex' => null]]])
        ->and(json_decode($variantes($jaTem), true))->toBe([['versao' => null, 'cor' => ['nome' => 'Azul', 'hex' => '#2367d1']]])
        ->and(json_decode($variantes($apagado), true))->toBe([['versao' => null, 'cor' => ['nome' => 'Preto', 'hex' => '#111111']]])
        ->and(DB::table('categorias')->where('grupo', 'cor')->count())->toBe(0)
        ->and(DB::table('categoria_produto')->whereIn('categoria_id', [$branco, $preto, $semHex])->count())->toBe(0)
        // os outros vínculos ficam
        ->and(DB::table('categoria_produto')->where('categoria_id', $tema->id)->pluck('produto_id')->all())->toBe([$flor->id]);

    // depois da migration, o filtro de cor acha o bicolor nas duas cores
    $ids = fn (string $slug) => collect($this->getJson("/api/produtos?filtros[cor][]=$slug")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids('preto'))->toBe([$flor->id, $titan->id])
        ->and($ids('branco'))->toBe([$titan->id]);
});

it('migration aborta sem alterar nada se brinde, recomendação ou segmento apontam para um nó de cor', function () {
    $preto = noDeCorLegado('Preto', '#111111', 1);
    $flor = createCatalogProduto('Flor Preto');
    marcarCor($flor->id, $preto);
    $brinde = createBrinde(['condicao_tipo' => 'valor_categoria', 'condicao_categoria_id' => $preto, 'condicao_valor' => 100]);

    expect(fn () => migrationCorVariante()->up())->toThrow(RuntimeException::class, "brindes: {$brinde->id}");
    expect(DB::table('categorias')->where('grupo', 'cor')->count())->toBe(1)
        ->and(DB::table('categoria_produto')->where('categoria_id', $preto)->count())->toBe(1)
        ->and(DB::table('produtos')->where('id', $flor->id)->value('variantes'))->toBeNull();
});

it('migration: down recria os nós de cor a partir das variantes (best-effort)', function () {
    comCores(createCatalogProduto('Titan'), ['Branco/Preto', '#ffffff']);
    $flor = comCores(createCatalogProduto('Flor'), ['Preto', '#111111']);

    migrationCorVariante()->down();

    $nos = DB::table('categorias')->where('grupo', 'cor')->orderBy('ordem')->get(['id', 'slug', 'metadata']);
    expect($nos->pluck('slug')->all())->toBe(['branco', 'preto'])
        ->and(json_decode($nos[0]->metadata, true))->toBe(['hex' => '#ffffff'])
        ->and(DB::table('categoria_produto')->where('categoria_id', $nos[1]->id)->count())->toBe(2)
        ->and($flor->fresh()->variantes)->not->toBeNull();
});
