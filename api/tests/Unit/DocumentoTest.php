<?php

use App\Support\Documento;

it('formata cpf e cnpj e devolve como veio o que não tem tamanho de documento', function (?string $raw, string $esperado) {
    expect(Documento::formatar($raw))->toBe($esperado);
})->with([
    'cpf só dígitos' => ['12345678909', '123.456.789-09'],
    'cnpj só dígitos' => ['45152267000132', '45.152.267/0001-32'],
    'cnpj já pontuado' => ['45.152.267/0001-32', '45.152.267/0001-32'],
    'cpf com espaços' => [' 123.456.789-09 ', '123.456.789-09'],
    'tamanho inválido fica como veio' => ['12345', '12345'],
    'nulo' => [null, ''],
]);
