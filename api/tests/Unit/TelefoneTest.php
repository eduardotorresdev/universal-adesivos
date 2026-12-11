<?php

use App\Support\Telefone;

// normalizarTelefone (ADR 0016 §2): pura, sem DB. Chave canônica = só dígitos + DDI 55.

it('strips formatting (parens, hyphen, space) to digits and prefixes DDI', function () {
    expect(Telefone::normalizar('(11) 98888-7777'))->toBe('5511988887777');
    expect(Telefone::normalizar('11 98888 7777'))->toBe('5511988887777');
    expect(Telefone::normalizar('11-98888-7777'))->toBe('5511988887777');
});

it('keeps the DDI when already present (with or without +55)', function () {
    expect(Telefone::normalizar('+55 (11) 98888-7777'))->toBe('5511988887777');
    expect(Telefone::normalizar('55 11 98888 7777'))->toBe('5511988887777');
    expect(Telefone::normalizar('5511988887777'))->toBe('5511988887777');
});

it('maps the same number in different formats to the same canonical key', function () {
    $formatos = [
        '(11) 98888-7777',
        '11988887777',
        '+55 11 98888-7777',
        '55 (11) 98888-7777',
    ];

    $chaves = array_map(fn ($f) => Telefone::normalizar($f), $formatos);

    expect(array_unique($chaves))->toHaveCount(1)
        ->and($chaves[0])->toBe('5511988887777');
});

it('prefixes DDI for a 10-digit landline without DDI', function () {
    expect(Telefone::normalizar('(11) 3333-4444'))->toBe('551133334444');
    expect(Telefone::normalizar('+55 11 3333-4444'))->toBe('551133334444');
});

it('returns empty string for input with no digits', function () {
    expect(Telefone::normalizar(''))->toBe('');
    expect(Telefone::normalizar(null))->toBe('');
    expect(Telefone::normalizar('abc'))->toBe('');
});
