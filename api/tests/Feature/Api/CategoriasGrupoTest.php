<?php

use App\Models\Categoria;
use App\Models\Segmento;
use App\Services\CategoriaService;
use Illuminate\Support\Facades\DB;

// ADR 0022, fase 1: nó de grupo != 'tipo' (moto, cor...) não vaza para nenhum leitor de categorias.

/** Insere o nó direto na tabela (`grupo` não é fillable; só a fase 2 em diante cria nós assim). */
function noDeGrupo(string $grupo, string $slug, ?int $paiId = null, array $extra = []): Categoria
{
    $id = DB::table('categorias')->insertGetId(array_merge([
        'title' => ucfirst($slug), 'slug' => $slug, 'status_id' => 1, 'parent_id' => $paiId,
        'ordem' => 0, 'grupo' => $grupo, 'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    return Categoria::withoutGlobalScope('grupo')->findOrFail($id);
}

it('o grupo padrão é tipo e a constante lista os 7 grupos', function () {
    expect(createTipo('capas')->fresh()->grupo)->toBe('tipo')
        ->and(Categoria::GRUPOS)->toBe(['tipo', 'moto', 'cilindrada', 'ano', 'cor', 'acabamento', 'tema']);
});

it('o escopo global esconde o nó e withoutGlobalScope o devolve', function () {
    createTipo('capas');
    noDeGrupo('cor', 'vermelho');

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
    noDeGrupo('cor', 'vermelho');

    expect((new \App\View\Components\Categorias)->categorias->pluck('slug')->all())->toBe(['capas']);
});

it('GET /api/categorias (vitrine) não lista nó de outro grupo', function () {
    createTipo('capas');
    noDeGrupo('moto', 'honda');

    expect(collect($this->getJson('/api/categorias')->assertOk()->json('data'))->pluck('slug')->all())->toBe(['capas']);
});

it('CategoriasController index (selects do CMS) e table não listam nó de outro grupo', function () {
    actingAsAdmin();
    createTipo('capas');
    noDeGrupo('cor', 'vermelho');

    expect(collect($this->getJson('/api/categorias/cadastros')->assertOk()->json())->pluck('slug')->all())->toBe(['capas']);
    expect(collect($this->getJson('/api/categorias/table')->assertOk()->json('records'))->pluck('slug')->all())->toBe(['capas']);
});

it('CategoriasController store: nó de outro grupo não colide em slug e não pode ser pai', function () {
    actingAsAdmin();
    $foto = createFoto();
    $cor = noDeGrupo('cor', 'vermelho');

    $this->postJson('/api/categorias', ['title' => 'Vermelho', 'status_id' => 1, 'foto_id' => $foto->id])->assertOk();
    expect(Categoria::where('slug', 'vermelho')->sole()->grupo)->toBe('tipo');

    $this->postJson('/api/categorias', ['title' => 'Filha', 'status_id' => 1, 'foto_id' => $foto->id, 'parent_id' => $cor->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
});

it('CategoriasController destroy: filho de outro grupo bloqueia e nó de outro grupo não é apagável por aqui', function () {
    actingAsAdmin();
    $tipo = createTipo('capas');
    $moto = noDeGrupo('moto', 'honda', $tipo->id);

    $this->deleteJson("/api/categorias/{$tipo->id}")->assertUnprocessable();
    $this->deleteJson("/api/categorias/{$moto->id}")->assertNotFound();
    expect(Categoria::withoutGlobalScope('grupo')->count())->toBe(2);
});

it('CategoriaRequest: título único por pai e slug único entre tipos (o site resolve o slug sem pai)', function () {
    actingAsAdmin();
    $foto = createFoto();
    noDeGrupo('cor', 'vermelho', null, ['title' => 'Vermelho']);
    $a = createTipo('a', 'A');
    $b = createTipo('b', 'B');
    createTipo('biz-a', 'Biz', $a);

    $payload = fn ($pai) => ['title' => 'Biz', 'status_id' => 1, 'foto_id' => $foto->id, 'parent_id' => $pai];
    $this->postJson('/api/categorias', $payload($a->id))->assertUnprocessable()->assertJsonValidationErrors(['title']);
    // Slug diferente ("biz-b"): título repetido sob outro pai passa na regra do request.
    $this->postJson('/api/categorias', ['title' => 'Biz B', 'status_id' => 1, 'foto_id' => $foto->id, 'parent_id' => $b->id])->assertOk();
    // Mesmo título e slug "biz" (já existente sob A) sob outro pai: o slug barra, mesmo com pais diferentes.
    createTipo('biz', 'Biz', $a);
    $this->postJson('/api/categorias', $payload($b->id))->assertUnprocessable()->assertJsonValidationErrors(['title']);
    $this->postJson('/api/categorias', ['title' => 'Vermelho', 'status_id' => 1, 'foto_id' => $foto->id])->assertOk();
});

it('CategoriaService::tipos e idsDosTipos ignoram nó de outro grupo', function () {
    $capas = createTipo('capas');
    createCatalogProduto('Capa', [], $capas);
    $cor = noDeGrupo('cor', 'vermelho');
    createCatalogProduto('Vermelho', [], $cor);
    noDeGrupo('moto', 'titan', $capas->id);

    $service = app(CategoriaService::class);

    expect($service->tipos(null, true)->pluck('slug')->all())->toBe(['capas'])
        ->and($service->tipos(null)->pluck('slug')->all())->toBe(['capas'])
        ->and($service->idsDosTipos(['vermelho']))->toBeNull()
        ->and($service->idsDosTipos(['capas']))->toBe([$capas->id]);
});

it('PreferenciasController::tiposProduto não aceita slug de nó de outro grupo', function () {
    createTipo('capas');
    noDeGrupo('cor', 'vermelho');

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
    $cor = noDeGrupo('cor', 'vermelho');

    $this->postJson('/api/produtos', ['title' => 'X', 'categoria_id' => $cor->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['categoria_id']);
});

it('RecomendacaoRequest rejeita gatilho_categoria_id de nó de outro grupo', function () {
    actingAsAdmin();
    $cor = noDeGrupo('cor', 'vermelho');

    $this->postJson('/api/recomendacoes', ['gatilho_tipo' => 'categoria', 'gatilho_categoria_id' => $cor->id])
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
    $cor = noDeGrupo('cor', 'vermelho');
    $segmento = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);

    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => $cor->id])->assertOk();
    $this->postJson("/api/segmentos/{$segmento->id}/categorias", ['categoria_id' => 99999])
        ->assertUnprocessable()->assertJsonValidationErrors(['categoria_id']);
});

it('SegmentosController::categorias lista também o nó de outro grupo vinculado, com o grupo', function () {
    actingAsAdmin();
    $segmento = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);
    $cor = noDeGrupo('cor', 'vermelho');
    $tipo = createTipo('capas');
    $segmento->categorias()->attach([$cor->id, $tipo->id]);

    expect(collect($this->getJson("/api/segmentos/{$segmento->id}/categorias")->assertOk()->json())->pluck('grupo', 'title')->all())->toBe(['Capas' => 'tipo', 'Vermelho' => 'cor']);
});
