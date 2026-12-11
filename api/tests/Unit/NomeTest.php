<?php

use App\Support\Nome;

it('nome_curto_e_o_primeiro_nome', function () {
    expect(Nome::curto('Maria da Silva'))->toBe('Maria');
});

it('nome_curto_pula_pronome_de_tratamento', function () {
    expect(Nome::curto('Dr. Máximo Cléber Faro Filho'))->toBe('Máximo')
        ->and(Nome::curto('Sra Ana Paula'))->toBe('Ana')
        ->and(Nome::curto('PROF. João'))->toBe('João');
});

it('nome_curto_tolera_vazio_e_so_tratamento', function () {
    expect(Nome::curto(null))->toBe('')
        ->and(Nome::curto('  '))->toBe('')
        ->and(Nome::curto('Dr.'))->toBe('Dr.');
});
