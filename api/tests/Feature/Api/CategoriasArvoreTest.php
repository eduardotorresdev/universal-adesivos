<?php

use App\Models\Categoria;
use App\Models\Preferencia;
use App\Models\Produto;

// ADR 0020, fase 1: o "tipo de produto" da barra do app é a categoria de 1º nível.

function tiposDoFiltro(): array
{
    return collect(test()->getJson('/api/categorias/facetas')->assertOk()->json('data'))
        ->firstWhere('slug', 'tipo_produto')['options'];
}

it('Faixa adesiva criada pelo CMS vira botão da barra e filtra seus produtos, sem deploy', function () {
    actingAsAdmin();
    seedCatalogStatus();

    $this->postJson('/api/categorias/nos', ['grupo' => 'tipo', 'title' => 'Faixa adesiva', 'status_id' => 1, 'foto_id' => createFoto()->id])->assertOk();
    $faixa = Categoria::where('slug', 'faixa-adesiva')->sole();
    $produto = createCatalogProduto('Faixa refletiva', [], $faixa);
    createCatalogProduto('Outro adesivo');

    expect(collect(tiposDoFiltro())->pluck('slug')->all())->toBe(['adesivos', 'faixa-adesiva']);

    $this->getJson('/api/produtos?filtros[tipo_produto][]=faixa-adesiva')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $produto->id);
});

it('filtra por tipo trazendo produtos da categoria e das filhas, e só das ativas', function () {
    $protetores = createTipo('protetores');
    $biz = createTipo('protetor-biz', 'Protetor Biz', $protetores);
    $inativa = createTipo('protetor-velho', 'Protetor velho', $protetores, ['status_id' => 2]);
    createTipo('capas');

    $filha = createCatalogProduto('Protetor Biz', [], $biz);
    $direto = createCatalogProduto('Protetor genérico', [], $protetores);
    createCatalogProduto('Protetor velho', [], $inativa);
    createCatalogProduto('Capa');

    $ids = collect($this->getJson('/api/produtos?filtros[tipo_produto][]=protetores')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids)->toBe([$filha->id, $direto->id]);

    $this->getJson('/api/categorias/contagens?filtros[tipo_produto][]=protetores')->assertJsonPath('data.total', 2);

    // Filha não é tipo: só o 1º nível vale como opção.
    $this->getJson('/api/produtos?filtros[tipo_produto][]=protetor-biz')->assertUnprocessable()->assertJsonValidationErrors(['filtros.tipo_produto']);
});

it('lista só tipos ativos com produto ativo, ordenados por ordem e depois título', function () {
    $z = createTipo('zeta', 'Zeta', null, ['ordem' => 0]);
    $a = createTipo('alfa', 'Alfa', null, ['ordem' => 5]);
    $filha = createTipo('beta-filha', 'Beta filha', createTipo('beta', 'Beta', null, ['ordem' => 0]));
    createTipo('vazio', 'Vazio');
    createTipo('inativo', 'Inativo', null, ['status_id' => 2]);

    createCatalogProduto('p1', [], $z);
    createCatalogProduto('p2', [], $a);
    createCatalogProduto('p3', [], $filha); // produto só na filha conta para o pai
    createCatalogProduto('p4', [], Categoria::where('slug', 'inativo')->first());
    createCatalogProduto('p5', [], Categoria::where('slug', 'vazio')->first())->update(['status_id' => 2]);

    expect(collect(tiposDoFiltro())->pluck('slug')->all())->toBe(['beta', 'zeta', 'alfa']);
});

it('tipo só com exclusivos some para quem não tem acesso, inclusive quando o produto está na filha (#181)', function () {
    $tipo = createTipo('exclusivos');
    $exclusivo = createCatalogProduto('Exclusivo', [], createTipo('exclusivos-filha', 'Filha', $tipo));
    $segmento = createSegmento();
    $segmento->produtos()->attach($exclusivo->id);

    expect(tiposDoFiltro())->toBe([]);

    $cliente = actingAsCliente();
    expect(tiposDoFiltro())->toBe([]);

    $segmento->clientes()->attach($cliente->id);
    expect(collect(tiposDoFiltro())->pluck('slug')->all())->toBe(['exclusivos']);
});

it('esconde do menu do site o 1º nível que tem filhas, mas mantém as demais', function () {
    $tipo = createTipo('protetores');
    createTipo('protetor-biz', 'Protetor Biz', $tipo);
    createTipo('faixa-adesiva', 'Faixa adesiva');

    expect((new \App\View\Components\Nav)->links->pluck('slug')->all())->toBe(['faixa-adesiva', 'protetor-biz']);
});

it('aceita como interesse qualquer categoria de 1º nível e recusa filhas', function () {
    $tipo = createTipo('capas');
    createTipo('capa-banco', 'Capa banco', $tipo);

    $this->postJson('/api/preferencias', ['dispositivo_id' => 'd1', 'interesses' => ['capas'], 'optin_whatsapp' => false, 'origem' => 'onboarding'])->assertCreated();
    expect(Preferencia::sole()->interesses)->toBe(['capas']);

    $this->postJson('/api/preferencias', ['dispositivo_id' => 'd1', 'interesses' => ['capa-banco'], 'optin_whatsapp' => false, 'origem' => 'onboarding'])
        ->assertUnprocessable()->assertJsonValidationErrors(['interesses.0']);
});

it('valida a árvore no CMS: no máximo 2 níveis; o slug não muda e a folha pode trocar de pai', function () {
    actingAsAdmin();
    $payload = fn (array $extra) => array_merge(['grupo' => 'tipo', 'status_id' => 1], $extra);

    $raiz = createTipo('raiz');
    $filha = createTipo('filha', 'Filha', $raiz);
    $outra = createTipo('outra');

    $this->postJson('/api/categorias/nos', $payload(['title' => 'Nova', 'parent_id' => $raiz->id, 'ordem' => 3]))->assertOk();
    expect(Categoria::where('slug', 'nova')->sole()->only(['parent_id', 'ordem']))->toBe(['parent_id' => $raiz->id, 'ordem' => 3]);

    // neto
    $this->postJson('/api/categorias/nos', $payload(['title' => 'Neto', 'parent_id' => $filha->id]))->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
    // folha pode trocar de pai (regras completas em ArvoreMoverTest)
    $this->putJson("/api/categorias/nos/{$filha->id}", ['title' => 'Filha', 'status_id' => 1, 'parent_id' => $outra->id])->assertOk();
    expect($filha->fresh()->only(['parent_id', 'slug']))->toBe(['parent_id' => $outra->id, 'slug' => 'filha']);
});

it('renomear a categoria no CMS não muda o slug (interesses e links do site dependem dele)', function () {
    actingAsAdmin();
    $manetes = createTipo('manetes', 'MANETES');

    $this->putJson("/api/categorias/nos/{$manetes->id}", ['title' => 'Manetes', 'status_id' => 1, 'foto_id' => createFoto()->id])->assertOk();

    expect($manetes->fresh()->only(['title', 'slug']))->toBe(['title' => 'Manetes', 'slug' => 'manetes']);
});

it('não apaga categoria que tem filhas (422), mas apaga a folha', function () {
    actingAsAdmin();
    $pai = createTipo('pai');
    $filha = createTipo('filha', 'Filha', $pai);

    $this->deleteJson("/api/categorias/nos/{$pai->id}")->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'filho'));
    expect($pai->fresh())->not->toBeNull();

    $this->deleteJson("/api/categorias/nos/{$filha->id}")->assertOk();
    $this->deleteJson("/api/categorias/nos/{$pai->id}")->assertOk();
});

it('tipo com slug duplicado entre categorias de 1º nível ainda filtra (soma as duas)', function () {
    $a = createTipo('faixa-adesiva', 'Faixa Adesiva');
    $b = createTipo('faixa-adesiva', 'Faixa-adesiva');
    $p1 = createCatalogProduto('Faixa um', [], $a);
    $p2 = createCatalogProduto('Faixa dois', [], $b);
    createCatalogProduto('Zzz alheio');

    $ids = collect($this->getJson('/api/produtos?filtros[tipo_produto][]=faixa-adesiva')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
    expect($ids)->toBe([$p1->id, $p2->id]);
});

it('pagina do site de slug duplicado lista os produtos de todas as categorias do slug', function () {
    $a = createTipo('faixa-adesiva', 'Faixa Adesiva');
    $b = createTipo('faixa-adesiva', 'Faixa-adesiva');
    createCatalogProduto('Produto Alfa7', [], $a);
    createCatalogProduto('Produto Beta7', [], $b);
    createCatalogProduto('Produto Gama7');

    $this->withoutVite()->get('/categorias/faixa-adesiva')->assertOk()->assertSee('Produto Alfa7')->assertSee('Produto Beta7')->assertDontSee('Produto Gama7');
});

it('tipos não repete botão quando o slug se repete', function () {
    createTipo('faixa-adesiva', 'Faixa Adesiva');
    createTipo('faixa-adesiva', 'Faixa-adesiva');
    createCatalogProduto('Qualquer', [], Categoria::where('slug', 'faixa-adesiva')->first());
    createCatalogProduto('Outro', [], Categoria::where('slug', 'faixa-adesiva')->latest('id')->first());
    expect(tiposDoFiltro())->toHaveCount(1);
});

it('categoria-pai (por id ou slug, API e site) lista os produtos das filhas ativas', function () {
    $faixa = createTipo('faixa-adesiva', 'Faixa adesiva');
    $filha = createTipo('faixa-refletiva', 'Faixa refletiva', $faixa);
    $inativa = createTipo('faixa-velha', 'Faixa velha', $faixa, ['status_id' => 2]);
    $daFilha = createCatalogProduto('Faixa refletiva 5m', [], $filha);
    createCatalogProduto('Faixa velha', [], $inativa);
    createCatalogProduto('Outro');

    $this->getJson("/api/produtos?categoria_id={$faixa->id}")->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $daFilha->id);
    $this->getJson('/api/produtos?categoria_slug=faixa-adesiva')->assertOk()->assertJsonPath('meta.total', 1);
    $this->withoutVite()->get('/categorias/faixa-adesiva')->assertOk()->assertSee('Faixa refletiva 5m')->assertDontSee('Outro');
});

it('slug duplicado: pagina do site e categoria_slug somam as filhas de todas as categorias do slug', function () {
    $a = createTipo('faixa-adesiva', 'Faixa Adesiva');
    $b = createTipo('faixa-adesiva', 'Faixa-adesiva');
    createCatalogProduto('Produto Delta8', [], createTipo('faixa-d', 'Faixa D', $a));
    createCatalogProduto('Produto Epsilon8', [], $b);
    createCatalogProduto('Produto Zeta8');

    $this->getJson('/api/produtos?categoria_slug=faixa-adesiva')->assertOk()->assertJsonPath('meta.total', 2);
    $this->withoutVite()->get('/categorias/faixa-adesiva')->assertOk()->assertSee('Produto Delta8')->assertSee('Produto Epsilon8')->assertDontSee('Produto Zeta8');
});
