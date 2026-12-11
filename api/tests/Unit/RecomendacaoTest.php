<?php

use App\Enums\GatilhoRecomendacao;
use App\Enums\TipoRecomendacaoEvento;
use App\Models\Recomendacao;
use App\Models\RecomendacaoEvento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('casts gatilho_tipo to the GatilhoRecomendacao enum', function () {
    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $recomendacao = Recomendacao::create([
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
    ])->fresh();

    expect($recomendacao->gatilho_tipo)->toBe(GatilhoRecomendacao::Produto);
});

it('GatilhoRecomendacao label maps each case', function () {
    expect(GatilhoRecomendacao::Produto->label())->toBe('Produto no carrinho');
    expect(GatilhoRecomendacao::Categoria->label())->toBe('Categoria no carrinho');
    expect(GatilhoRecomendacao::Global->label())->toBe('Global (baseline)');
});

it('TipoRecomendacaoEvento label maps each case', function () {
    expect(TipoRecomendacaoEvento::Disparo->label())->toBe('Disparo');
    expect(TipoRecomendacaoEvento::Servida->label())->toBe('Servida');
    expect(TipoRecomendacaoEvento::Vista->label())->toBe('Vista');
    expect(TipoRecomendacaoEvento::Conversao->label())->toBe('Conversão');
});

it('scopeAtivas excludes inativos', function () {
    ['produto' => $gatilho] = makeCatalogProduct();
    ['produto' => $recomendado] = makeCatalogProduct();

    $ativa = Recomendacao::create([
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
        'ativo' => true,
    ]);

    Recomendacao::create([
        'gatilho_tipo' => 'produto',
        'gatilho_produto_id' => $gatilho->id,
        'produto_recomendado_id' => $recomendado->id,
        'ativo' => false,
    ]);

    $ativas = Recomendacao::ativas()->get();

    expect($ativas)->toHaveCount(1);
    expect($ativas->first()->id)->toBe($ativa->id);
});

it('casts tipo to the TipoRecomendacaoEvento enum on RecomendacaoEvento', function () {
    $evento = RecomendacaoEvento::create([
        'tipo' => 'servida',
    ])->fresh();

    expect($evento->tipo)->toBe(TipoRecomendacaoEvento::Servida);
});

it('RecomendacaoEvento does not maintain updated_at', function () {
    $evento = RecomendacaoEvento::create([
        'tipo' => 'servida',
    ])->fresh();

    expect($evento->updated_at)->toBeNull();
});
