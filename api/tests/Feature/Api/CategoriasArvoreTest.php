<?php

use App\Models\Categoria;
use App\Models\Filtro;
use App\Models\FiltroOpcao;
use App\Models\Preferencia;
use App\Models\Produto;

// ADR 0020, fase 1: o "tipo de produto" da barra do app é a categoria de 1º nível.

function tiposDoFiltro(): array
{
    return collect(test()->getJson('/api/filtros')->assertOk()->json('data'))
        ->firstWhere('slug', 'tipo_produto')['options'];
}

it('Faixa adesiva criada pelo CMS vira botão da barra e filtra seus produtos, sem deploy', function () {
    actingAsAdmin();
    seedCatalogStatus();
    $foto = createFoto();

    $this->postJson('/api/categorias', ['title' => 'Faixa adesiva', 'status_id' => 1, 'foto_id' => $foto->id])->assertOk();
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

    $this->getJson('/api/filtros/previews?filtros[tipo_produto][]=protetores')->assertJsonPath('data.total', 2);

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

it('esconde do site e de /api/categorias o 1º nível que tem filhas, mas mantém as demais', function () {
    $tipo = createTipo('protetores');
    createTipo('protetor-biz', 'Protetor Biz', $tipo);
    createTipo('faixa-adesiva', 'Faixa adesiva');

    expect(collect($this->getJson('/api/categorias')->assertOk()->json('data'))->pluck('slug')->all())
        ->toBe(['faixa-adesiva', 'protetor-biz']);
});

it('aceita como interesse qualquer categoria de 1º nível e recusa filhas', function () {
    $tipo = createTipo('capas');
    createTipo('capa-banco', 'Capa banco', $tipo);

    $this->postJson('/api/preferencias', ['dispositivo_id' => 'd1', 'interesses' => ['capas'], 'optin_whatsapp' => false, 'origem' => 'onboarding'])->assertCreated();
    expect(Preferencia::sole()->interesses)->toBe(['capas']);

    $this->postJson('/api/preferencias', ['dispositivo_id' => 'd1', 'interesses' => ['capa-banco'], 'optin_whatsapp' => false, 'origem' => 'onboarding'])
        ->assertUnprocessable()->assertJsonValidationErrors(['interesses.0']);
});

it('valida a árvore no CMS: 2 níveis, sem ciclo e sem pai em quem tem filhas', function () {
    actingAsAdmin();
    $foto = createFoto();
    $payload = fn (array $extra) => array_merge(['status_id' => 1, 'foto_id' => $foto->id], $extra);

    $raiz = createTipo('raiz');
    $filha = createTipo('filha', 'Filha', $raiz);
    $outra = createTipo('outra');

    $this->postJson('/api/categorias', $payload(['title' => 'Nova', 'parent_id' => $raiz->id, 'ordem' => 3]))->assertOk();
    expect(Categoria::where('slug', 'nova')->sole()->only(['parent_id', 'ordem']))->toBe(['parent_id' => $raiz->id, 'ordem' => 3]);

    // neto
    $this->postJson('/api/categorias', $payload(['title' => 'Neto', 'parent_id' => $filha->id]))->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
    // ciclo: a própria categoria
    $this->putJson("/api/categorias/{$raiz->id}", $payload(['title' => 'Raiz', 'parent_id' => $raiz->id]))->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
    // quem tem filhas não ganha pai
    $this->putJson("/api/categorias/{$raiz->id}", $payload(['title' => 'Raiz', 'parent_id' => $outra->id]))->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
    // folha pode trocar de pai
    $this->putJson("/api/categorias/{$filha->id}", $payload(['title' => 'Filha', 'parent_id' => $outra->id]))->assertOk();
    expect($filha->fresh()->parent_id)->toBe($outra->id);
});

it('migration de dados: tipos viram categorias de 1º nível, as de hoje viram filhas e o relatório lista as mudanças', function () {
    seedCatalogStatus();
    $filtro = createFiltro('tipo_produto', 'Tipo de produto');
    foreach (['protetores' => 'Protetores', 'rodas' => 'Rodas', 'manetes' => 'Manetes', 'adesivos' => 'Adesivos', 'vestuario' => 'Vestuário', 'utilitarios' => 'Utilitarios', 'amarracao' => 'Amarracao'] as $slug => $label) {
        $opcoes[$slug] = createOpcao($filtro, $slug, $label);
    }
    $cor = createOpcao(createFiltro('cor', 'Cor'), 'vermelho', 'Vermelho');

    $mk = fn (int $id, string $title, string $slug) => Categoria::create(['id' => $id, 'title' => $title, 'slug' => $slug, 'status_id' => 1]);
    $biz = $mk(1, 'ADESIVO PROTETOR BIZ', 'adesivo-protetor-biz');          // mapa: protetores
    $roda = $mk(15, 'ADESIVOS DE RODA', 'adesivos-de-roda');                 // decisão: filha de Rodas
    $variados = $mk(11, 'PRODUTOS VARIADOS', 'produtos-variados');           // mapa: utilitarios
    $manetes = $mk(17, 'MANETES', 'manetes');                                // colide com o slug do tipo
    $pop = $mk(24, 'ADESIVO PROT. POP 110i', 'adesivo-prot-pop-110i');       // decisão: protetores
    $colete = $mk(25, 'COLETE INFANTIL', 'colete-infantil');                 // decisão: vestuario
    $faixa = $mk(40, 'Faixa adesiva', 'faixa-adesiva');                      // criada no CMS: fora do mapa

    $pBiz = createCatalogProduto('Protetor', [$opcoes['protetores']->id, $cor->id], $biz);
    $pRoda = createCatalogProduto('Adesivo roda', [$opcoes['adesivos']->id, $opcoes['rodas']->id], $roda);
    $pFaixa = createCatalogProduto('Faixa', [], $faixa);
    $pCinta = createCatalogProduto('Cinta de Amarração Fechada', [$opcoes['utilitarios']->id, $opcoes['amarracao']->id], $variados); // tipo veio do título
    createCatalogProduto('Fita comum', [$opcoes['utilitarios']->id], $variados);

    (require database_path('migrations/2026_11_30_000002_migrate_tipo_produto_to_categorias.php'))->up();

    $raiz = fn (string $slug) => Categoria::where('slug', $slug)->whereNull('parent_id')->first();
    expect($biz->fresh()->parent_id)->toBe($raiz('protetores')->id)
        ->and($roda->fresh()->parent_id)->toBe($raiz('rodas')->id)            // ADESIVOS DE RODA sob Rodas; produtos não mudam
        ->and($pRoda->fresh()->categoria_id)->toBe($roda->id)
        ->and($pCinta->fresh()->categoria_id)->toBe($raiz('amarracao')->id) // "Cinta" de PRODUTOS VARIADOS fica em amarração
        ->and($raiz('amarracao')->status_id)->toBe(1)                       // tipo que recebeu produto é ativado
        ->and($raiz('manetes')->id)->toBe($manetes->id)                      // reaproveitada, sem duplicar o slug
        ->and(Categoria::where('slug', 'manetes')->count())->toBe(1)
        ->and($pop->fresh()->parent_id)->toBe($raiz('protetores')->id)
        ->and($colete->fresh()->parent_id)->toBe($raiz('vestuario')->id)
        ->and($raiz('vestuario')->status_id)->toBe(1)
        ->and($faixa->fresh()->parent_id)->toBeNull()                         // vira 1º nível
        ->and($raiz('adesivos')->status_id)->toBe(2)                          // tipo sem categoria nem produto nasce inativo
        ->and($raiz('protetores')->status_id)->toBe(1)
        ->and(Filtro::where('slug', 'tipo_produto')->exists())->toBeFalse()
        ->and(FiltroOpcao::where('slug', 'rodas')->exists())->toBeFalse()
        ->and($pBiz->fresh()->FiltroOpcoes->pluck('slug')->all())->toBe(['vermelho']);

    expect(collect(tiposDoFiltro())->pluck('slug')->all())->toBe(['amarracao', 'faixa-adesiva', 'protetores', 'rodas', 'utilitarios']);
    expect(Categoria::count())->toBe(7 + 7 - 1);

    // idempotente: rodar de novo não duplica nada
    (require database_path('migrations/2026_11_30_000002_migrate_tipo_produto_to_categorias.php'))->up();
    expect(Categoria::count())->toBe(7 + 7 - 1);
});

it('migration de dados: sem as categorias 24–26 no banco, os tipos criados com esses ids continuam de 1º nível', function () {
    seedCatalogStatus();
    $filtro = createFiltro('tipo_produto', 'Tipo de produto');
    foreach (['protetores' => 'Protetores', 'kit-tank' => 'Kit Tank', 'capas' => 'Capas', 'vestuario' => 'Vestuário'] as $slug => $label) {
        createOpcao($filtro, $slug, $label);
    }
    $capa = Categoria::create(['id' => 23, 'title' => 'CAPA', 'slug' => 'capa', 'status_id' => 1]); // próximos ids: 24, 25, 26
    createCatalogProduto('Capa', [], $capa);

    (require database_path('migrations/2026_11_30_000002_migrate_tipo_produto_to_categorias.php'))->up();

    expect(Categoria::whereIn('slug', ['protetores', 'kit-tank', 'capas', 'vestuario'])->whereNotNull('parent_id')->pluck('slug')->all())->toBe([]);
});

it('renomear a categoria no CMS não muda o slug (interesses e links do site dependem dele)', function () {
    actingAsAdmin();
    $manetes = createTipo('manetes', 'MANETES');

    $this->putJson("/api/categorias/{$manetes->id}", ['title' => 'Manetes', 'status_id' => 1, 'foto_id' => createFoto()->id])->assertOk();

    expect($manetes->fresh()->only(['title', 'slug']))->toBe(['title' => 'Manetes', 'slug' => 'manetes']);
});

it('não apaga categoria que tem filhas (422), mas apaga a folha', function () {
    actingAsAdmin();
    $pai = createTipo('pai');
    $filha = createTipo('filha', 'Filha', $pai);

    $this->deleteJson("/api/categorias/{$pai->id}")->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'filhas'));
    expect($pai->fresh())->not->toBeNull();

    $this->deleteJson("/api/categorias/{$filha->id}")->assertOk();
    $this->deleteJson("/api/categorias/{$pai->id}")->assertOk();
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
    expect(app(\App\Services\CategoriaService::class)->tipos(null))->toHaveCount(1);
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
