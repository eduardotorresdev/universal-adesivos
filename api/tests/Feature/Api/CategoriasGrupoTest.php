<?php

use App\Models\Categoria;
use App\Models\Segmento;
use Illuminate\Support\Facades\DB;

// ADR 0022, fase 1: nó de grupo != 'tipo' (moto, tema...) não vaza para nenhum leitor de categorias.

/** Insere o nó direto na tabela (`grupo` não é fillable; só a fase 2 em diante cria nós assim). */
function noDeGrupo(string $grupo, string $slug, ?int $paiId = null, array $extra = []): Categoria
{
    $id = DB::table('categorias')->insertGetId(array_merge([
        'title' => ucfirst($slug), 'slug' => $slug, 'status_id' => 1, 'parent_id' => $paiId,
        'ordem' => 0, 'grupo' => $grupo, 'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    return Categoria::withoutGlobalScope('grupo')->findOrFail($id);
}

it('o grupo padrão é tipo e a constante lista os 6 grupos (cor é variante, não grupo)', function () {
    expect(createTipo('capas')->fresh()->grupo)->toBe('tipo')
        ->and(Categoria::GRUPOS)->toBe(['tipo', 'moto', 'cilindrada', 'ano', 'acabamento', 'tema']);
});

it('o escopo global esconde o nó e withoutGlobalScope o devolve', function () {
    createTipo('capas');
    noDeGrupo('tema', 'vermelho');

    expect(Categoria::pluck('slug')->all())->toBe(['capas'])
        ->and(Categoria::withoutGlobalScope('grupo')->count())->toBe(2);
});

it('Nav (menu do site) não lista nó de outro grupo', function () {
    createTipo('capas');
    noDeGrupo('moto', 'honda');

    expect((new \App\View\Components\Nav)->links->pluck('slug')->all())->toBe(['capas']);
});

it('componente Categorias (carrossel do site) não lista nó de outro grupo', function () {
    createTipo('capas');
    noDeGrupo('tema', 'vermelho');

    expect((new \App\View\Components\Categorias)->categorias->pluck('slug')->all())->toBe(['capas']);
});

it('facetas do app: tipo_produto não lista nó de outro grupo', function () {
    createCatalogProduto('Capa', [], createTipo('capas'));
    noDeGrupo('moto', 'honda');

    expect(collect($this->getJson('/api/categorias/facetas')->assertOk()->json('data.0.options'))->pluck('slug')->all())->toBe(['capas']);
});

it('categorias/nos?grupo=tipo (selects do CMS) não lista nó de outro grupo', function () {
    actingAsAdmin();
    createTipo('capas');
    noDeGrupo('tema', 'vermelho');

    expect(collect($this->getJson('/api/categorias/nos?grupo=tipo')->assertOk()->json('data'))->pluck('slug')->all())->toBe(['capas']);
});

it('categorias/nos cria tipo: nó de outro grupo não colide em slug e não pode ser pai', function () {
    actingAsAdmin();
    $outroGrupo = noDeGrupo('tema', 'vermelho');

    $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Vermelho', 'status_id' => 1])->assertOk();
    expect(Categoria::where('slug', 'vermelho')->sole()->grupo)->toBe('tipo');

    $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Filha', 'status_id' => 1, 'parent_id' => $outroGrupo->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
});

it('categorias/nos apaga tipo: filho de outro grupo bloqueia', function () {
    actingAsAdmin();
    $tipo = createTipo('capas');
    noDeGrupo('moto', 'honda', $tipo->id);

    $this->deleteJson("/api/categorias/nos/{$tipo->id}")->assertUnprocessable();
    expect(Categoria::withoutGlobalScope('grupo')->count())->toBe(2);
});

it('categorias/nos: slug único entre tipos (o site resolve o slug sem pai) e título único por nível', function () {
    actingAsAdmin();
    noDeGrupo('tema', 'vermelho', null, ['title' => 'Vermelho']);
    $a = createTipo('a', 'A');
    $b = createTipo('b', 'B');
    createTipo('biz', 'Biz', $a);

    $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Biz', 'status_id' => 1, 'parent_id' => $b->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['title']);
    $bizB = $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Biz B', 'status_id' => 1, 'parent_id' => $b->id])->assertOk()->json('data.id');
    $this->putJson("/api/categorias/nos/{$bizB}", ['title' => 'Biz', 'status_id' => 1])->assertOk();
    $outra = $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Outra', 'status_id' => 1, 'parent_id' => $b->id])->json('data.id');
    $this->putJson("/api/categorias/nos/{$outra}", ['title' => 'Biz', 'status_id' => 1])->assertUnprocessable()->assertJsonValidationErrors(['title']);
    $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Vermelho', 'status_id' => 1])->assertOk();
});

it('filtro tipo_produto ignora nó de outro grupo (slug de tema não é tipo)', function () {
    $capas = createTipo('capas');
    createCatalogProduto('Capa', [], $capas);
    noDeGrupo('tema', 'vermelho');

    $this->getJson('/api/produtos?filtros[tipo_produto][]=vermelho')->assertUnprocessable()->assertJsonValidationErrors(['filtros.tipo_produto']);
    $this->getJson('/api/produtos?filtros[tipo_produto][]=capas')->assertOk()->assertJsonPath('meta.total', 1);
});

it('PreferenciasController::tiposProduto não aceita slug de nó de outro grupo', function () {
    createTipo('capas');
    noDeGrupo('tema', 'vermelho');

    $this->postJson('/api/preferencias', [
        'dispositivo_id' => 'dev-1', 'interesses' => ['capas', 'vermelho'], 'optin_whatsapp' => false, 'origem' => 'onboarding',
    ])->assertUnprocessable()->assertJsonValidationErrors(['interesses.1']);
});

it('Site/ProdutosController: /categorias/{slug} não traz produto de nó de outro grupo com o mesmo slug', function () {
    $this->withoutVite();
    $tipo = createTipo('biz');
    $moto = noDeGrupo('moto', 'biz');
    createCatalogProduto('Protetor do tipo', [], $tipo);
    $fora = createCatalogProduto('Produto no nó moto', [], createTipo('outro'));
    DB::table('produtos')->where('id', $fora->id)->update(['categoria_id' => $moto->id]);

    $this->get('/categorias/biz')->assertOk()->assertSee('Protetor do tipo')->assertDontSee('Produto no nó moto');
});

it('ProdutoRequest rejeita categoria_id de nó de outro grupo', function () {
    actingAsAdmin();
    $outroGrupo = noDeGrupo('tema', 'vermelho');

    $this->postJson('/api/produtos', ['title' => 'X', 'categoria_id' => $outroGrupo->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['categoria_id']);
});

it('RecomendacaoRequest rejeita gatilho_categoria_id de nó de outro grupo', function () {
    actingAsAdmin();
    $outroGrupo = noDeGrupo('tema', 'vermelho');

    $this->postJson('/api/recomendacoes', ['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $outroGrupo->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['gatilho_categoria_id']);
});

it('BrindeRequest rejeita condicao_categoria_id de nó de outro grupo', function () {
    actingAsAdmin();
    $moto = noDeGrupo('moto', 'honda');

    $this->postJson('/api/brindes', ['nome' => 'X', 'condicao_tipo' => 'valor_categoria', 'condicao_categoria_id' => $moto->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['condicao_categoria_id']);
});

// ADR 0022, fase 3a (decisão 3): segmento vale para QUALQUER nó, então a proteção da fase 1 aqui foi trocada.
it('SegmentosController::addCategoria aceita nó de outro grupo mas rejeita id inexistente', function () {
    actingAsAdmin();
    $outroGrupo = noDeGrupo('tema', 'vermelho');
    $segmento = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);

    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $outroGrupo->id])->assertOk();
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => 99999])
        ->assertUnprocessable()->assertJsonValidationErrors(['categoria_id']);
});

it('SegmentosController::categorias lista também o nó de outro grupo vinculado, com o grupo', function () {
    actingAsAdmin();
    $segmento = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);
    $outroGrupo = noDeGrupo('tema', 'vermelho');
    $tipo = createTipo('capas');
    $segmento->categorias()->attach([$outroGrupo->id, $tipo->id]);

    expect(collect($this->getJson("/api/segmentos/{$segmento->id}/categorias")->assertOk()->json())->pluck('grupo', 'title')->all())->toBe(['Capas' => 'tipo', 'Vermelho' => 'tema']);
});
