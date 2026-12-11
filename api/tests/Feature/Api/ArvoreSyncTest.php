<?php

use App\Models\Categoria;
use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Produto;
use App\Services\FiltroSyncService;

// ADR 0022, 3a (B5): o deploy (FiltroSyncService) só CRIA o que falta; edição do CMS não volta, e depois da migração
// o vínculo de filtro deixa de ser deduzido pelo título do produto.

it('B5: syncDefaults não desfaz renomear, desativar, reordenar, mudar cor nem apagar feitos pelo CMS', function () {
    actingAsAdmin();
    $f = montarDePara();
    $no = fn ($g, $s) => Categoria::withoutGlobalScope('grupo')->where('grupo', $g)->where('slug', $s)->firstOrFail();
    $put = fn ($n, array $d) => $this->putJson("/api/categorias/nos/{$n->id}", $d + ['title' => $n->title, 'status_id' => $n->status_id])->assertOk();

    $put($no('moto', 'yamaha'), ['title' => 'Yamaha Motor']);
    $put($no('tema', 'fox'), ['status_id' => 2]);
    $put($no('cor', 'azul'), ['hex' => '#0000ff']);
    $put($no('cilindrada', '150'), ['ordem' => 99]);
    $this->deleteJson('/api/categorias/nos/'.$no('tema', 'asa')->id)->assertOk();
    Filtro::where('slug', 'acabamento')->update(['is_active' => false, 'label' => 'Acab.']);
    $contagem = FiltroOpcao::count();

    app(FiltroSyncService::class)->syncDefaults();

    $o = fn ($filtro, $slug) => FiltroOpcao::whereHas('Filtro', fn ($q) => $q->where('slug', $filtro))->where('slug', $slug)->firstOrFail();
    expect($o('marca_moto', 'yamaha')->label)->toBe('Yamaha Motor')
        ->and($o('tema', 'fox')->is_active)->toBeFalse()
        ->and($o('cor', 'azul')->metadata)->toBe(['hex' => '#0000ff'])
        ->and($o('cilindrada', '150')->sort_order)->toBe(99)
        ->and($o('tema', 'asa')->is_active)->toBeFalse()
        ->and(Categoria::withoutGlobalScope('grupo')->withTrashed()->where('legado_ref', 'filtro_opcao:'.$o('tema', 'asa')->id)->first()->trashed())->toBeTrue()
        ->and(Filtro::firstWhere('slug', 'acabamento')->only(['is_active', 'label']))->toBe(['is_active' => false, 'label' => 'Acab.'])
        ->and(FiltroOpcao::count())->toBe($contagem);
    expect($no('moto', 'yamaha')->title)->toBe('Yamaha Motor')->and($no('tema', 'fox')->status_id)->toBe(2);
});

it('B5/R8: antes da migração o deploy deduz vínculos pelo título; depois dela só para produto sem nenhum vínculo', function () {
    $f = montarDePara();
    $titan = Produto::create(['title' => 'Capa Titan 150 vermelha', 'status_id' => 1, 'categoria_id' => $f['pais']['Capas']->id]);

    app(FiltroSyncService::class)->syncDefaults();
    $slugs = fn (Produto $p) => $p->FiltroOpcoes()->pluck('slug')->all();
    expect($slugs($titan))->toContain('titan', '150', 'vermelho');

    $this->artisan('catalogo:migrar-arvore --force')->assertSuccessful();
    $novo = Produto::create(['title' => 'Capa Bros 160 azul', 'status_id' => 1, 'categoria_id' => $f['pais']['Capas']->id]);
    app(FiltroSyncService::class)->syncDefaults();

    // N2: produto novo (sem vínculo) ainda é deduzido, até a 3b entregar a tela "Onde aparece"
    expect($slugs($novo))->toContain('bros', '160', 'azul');
    $neutro = Produto::create(['title' => 'Protetor Biz Novo', 'status_id' => 1, 'categoria_id' => $f['pais']['Protetores']->id]);
    app(FiltroSyncService::class)->syncDefaults();
    expect($slugs($neutro))->toContain('biz');
    // produto com vínculo cadastrado não é tocado pelo deploy
    $curado = Produto::create(['title' => 'Capa Biz curada', 'status_id' => 1, 'categoria_id' => $f['pais']['Capas']->id]);
    $curado->FiltroOpcoes()->sync([FiltroOpcao::where('slug', 'yamaha')->whereHas('Filtro', fn ($q) => $q->where('slug', 'marca_moto'))->value('id')]);
    app(FiltroSyncService::class)->syncDefaults();
    expect($slugs($curado))->toBe(['yamaha'])->and($slugs($titan))->toContain('titan');
});
