<?php

use App\Enums\CondicaoBrinde;
use App\Enums\PublicoBrinde;
use App\Models\Brinde;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('casts condicao_tipo to the CondicaoBrinde enum', function () {
    ['produto' => $p] = makeCatalogProduct();

    $brinde = Brinde::create([
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->fresh();

    expect($brinde->condicao_tipo)->toBe(CondicaoBrinde::ValorTotal);
});

it('casts publico to the PublicoBrinde enum', function () {
    ['produto' => $p] = makeCatalogProduct();

    $brinde = Brinde::create([
        'nome' => 'Chaveiro grátis',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 250,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
    ])->fresh();

    expect($brinde->publico)->toBe(PublicoBrinde::Ambos);
});

it('CondicaoBrinde label maps each case', function () {
    expect(CondicaoBrinde::ValorTotal->label())->toBe('Valor total do carrinho');
    expect(CondicaoBrinde::ValorCategoria->label())->toBe('Valor por categoria');
    expect(CondicaoBrinde::ProdutoGatilho->label())->toBe('Produto gatilho');
});

it('PublicoBrinde label maps each case', function () {
    expect(PublicoBrinde::Convidado->label())->toBe('Convidado');
    expect(PublicoBrinde::Logado->label())->toBe('Logado');
    expect(PublicoBrinde::Ambos->label())->toBe('Ambos');
});

it('scopeDisponiveis excludes inativos and expired', function () {
    ['produto' => $p] = makeCatalogProduct();

    $ativo = Brinde::create([
        'nome' => 'Ativo e vigente',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'ativo' => true,
    ]);

    Brinde::create([
        'nome' => 'Inativo',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'ativo' => false,
    ]);

    Brinde::create([
        'nome' => 'Vencido',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'ativo' => true,
        'validade' => today('America/Sao_Paulo')->subDay()->toDateString(),
    ]);

    $disponiveis = Brinde::disponiveis()->get();

    expect($disponiveis)->toHaveCount(1);
    expect($disponiveis->first()->id)->toBe($ativo->id);
});

it('scopeDisponiveis mantém o brinde até o fim do último dia no horário de Brasília (#116)', function () {
    ['produto' => $p] = makeCatalogProduct();

    // 22h de Brasília do último dia = 01h UTC do dia seguinte.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-20 22:00', 'America/Sao_Paulo'));

    Brinde::create([
        'nome' => 'Vale até hoje',
        'condicao_tipo' => 'valor_total',
        'condicao_valor' => 100,
        'brinde_produto_id' => $p->id,
        'publico' => 'ambos',
        'ativo' => true,
        'validade' => '2026-12-20',
    ]);

    expect(Brinde::disponiveis()->count())->toBe(1);

    $this->travelTo(\Carbon\Carbon::parse('2026-12-21 00:01', 'America/Sao_Paulo'));

    expect(Brinde::disponiveis()->count())->toBe(0);
});
