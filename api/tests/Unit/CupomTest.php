<?php

use App\Enums\TipoCupom;
use App\Models\Cupom;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('normalizes codigo to uppercase and strips spaces on set', function () {
    $cupom = new Cupom();
    $cupom->codigo = ' ab c1 ';

    expect($cupom->codigo)->toBe('ABC1');
});

it('casts tipo to the TipoCupom enum', function () {
    $cupom = Cupom::create([
        'codigo' => 'MOTO10',
        'tipo' => 'percent',
        'valor' => 10,
    ])->fresh();

    expect($cupom->tipo)->toBe(TipoCupom::Percent);
});

it('TipoCupom label maps each case', function () {
    expect(TipoCupom::Percent->label())->toBe('Percentual');
    expect(TipoCupom::Fixed->label())->toBe('Valor fixo');
});
