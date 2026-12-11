<?php

use App\Models\Categoria;
use App\Models\Segmento;
use App\Services\CategoriaArvoreService;
use App\Services\FiltroSyncService;
use Illuminate\Support\Facades\DB;

// ADR 0022, 3a: vínculo produto-nós (B3, B4) e segmento herdado pelo espelho (B6). Helpers de montarDePara() em ArvoreCatalogoTest.

function noMoto(string $slug): Categoria
{
    return Categoria::withoutGlobalScope('grupo')->where('grupo', 'moto')->where('slug', $slug)->firstOrFail();
}

it('B3: reenviar o mesmo PUT é idempotente e preserva a marca ancestral (o produto segue em filtros[marca_moto][]=honda)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $p = $f['produtos']['Gravata universal'];
    $titan = noMoto('titan');
    $honda = noMoto('honda');

    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$titan->id]])->assertOk()
        ->assertJsonPath('categoria_ids', [$titan->id, $honda->id]);
    $primeira = estadoDoProduto($p->id);

    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$titan->id]])->assertOk()
        ->assertJsonPath('categoria_ids', [$titan->id, $honda->id]);

    expect(estadoDoProduto($p->id))->toBe($primeira)
        ->and(idsDoFiltro(['filtros' => ['marca_moto' => ['honda']]]))->toContain($p->id);

    // tirar o modelo e mandar vazio remove tudo, inclusive a marca (substituição total)
    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => []])->assertOk();
    expect($p->FiltroOpcoes()->count())->toBe(0);
});

it('B4: PUT com o id da subcategoria antiga (vínculo legado) não dá 500 e não perde o vínculo legado', function () {
    actingAsAdmin();
    $f = montarDePara();
    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $this->artisan('catalogo:migrar-arvore --finalizar --force')->assertSuccessful();
    $p = $f['produtos']['Gravata fan titan'];
    $sub = Categoria::firstWhere('slug', 'adesivo-prot-tank-mod-gravata');
    $titan = noMoto('titan');

    $r = $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$sub->id, $titan->id]])->assertOk();
    expect($r->json('categoria_ids'))->not->toContain($sub->id)->and($r->json('categoria_ids'))->toContain($titan->id);

    expect(DB::table('categoria_produto')->where('produto_id', $p->id)->where('categoria_id', $sub->id)->pluck('origem')->all())->toBe(['legado']);
});

it('B6: produto ligado por vínculo legado a um nó com segmento fica exclusivo depois do espelho (sem vazar para o visitante)', function () {
    actingAsAdmin();
    $f = montarDePara();
    $seg = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);
    $yamaha = noMoto('yamaha');
    DB::table('categoria_segmento')->insert(['categoria_id' => $yamaha->id, 'segmento_id' => $seg->id, 'created_at' => now(), 'updated_at' => now()]);
    $p = $f['produtos']['Gravata universal'];
    expect(DB::table('produto_segmento')->where('produto_id', $p->id)->count())->toBe(0);

    // o legado ganha "yamaha" fora do CMS (ex.: heurística do deploy); o espelho precisa herdar o segmento
    DB::table('produto_filtro_opcoes')->insert(['produto_id' => $p->id, 'filtro_opcao_id' => (int) substr($yamaha->legado_ref, 13)]);
    app(FiltroSyncService::class)->syncDefaults();

    expect(DB::table('produto_segmento')->where('produto_id', $p->id)->where('segmento_id', $seg->id)->where('origem', 'categoria')->exists())->toBeTrue();
    $this->getJson("/api/produtos/{$p->id}")->assertNotFound();

    // e sai quando o vínculo legado some
    DB::table('produto_filtro_opcoes')->where('produto_id', $p->id)->where('filtro_opcao_id', (int) substr($yamaha->legado_ref, 13))->delete();
    app(CategoriaArvoreService::class)->sincronizarEspelho();
    expect(DB::table('produto_segmento')->where('produto_id', $p->id)->where('segmento_id', $seg->id)->exists())->toBeFalse();
});

it('B6: nó criado pelo CRUD com segmento herdado do pai: o modelo novo já nasce com os produtos exclusivos', function () {
    actingAsAdmin();
    $f = montarDePara();
    $seg = Segmento::create(['nome' => 'Revenda', 'ativo' => true]);
    $marca = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'marca', 'title' => 'Suzuki', 'status_id' => 1])->json('data');
    DB::table('categoria_segmento')->insert(['categoria_id' => $marca['id'], 'segmento_id' => $seg->id, 'created_at' => now(), 'updated_at' => now()]);
    $modelo = $this->postJson('/api/categorias/nos', ['grupo' => 'moto', 'papel' => 'modelo', 'title' => 'GSX', 'parent_id' => $marca['id'], 'status_id' => 1])->json('data');
    $p = $f['produtos']['Gravata universal'];

    $this->putJson("/api/produtos/{$p->id}/categorias", ['categoria_ids' => [$modelo['id']]])->assertOk();

    expect(DB::table('produto_segmento')->where('produto_id', $p->id)->where('segmento_id', $seg->id)->exists())->toBeTrue();
    $this->getJson("/api/produtos/{$p->id}")->assertNotFound();
});
