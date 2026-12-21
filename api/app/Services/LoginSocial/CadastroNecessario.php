<?php

namespace App\Services\LoginSocial;

/** Login social de um e-mail sem Cliente: o app abre o cadastro da loja já com o e-mail (e o nome, no Google). */
final class CadastroNecessario
{
    const MENSAGEM = 'Ainda não há cadastro com este e-mail. Complete os dados da sua loja para continuar.';

    public function __construct(public readonly string $email, public readonly string $nome)
    {
    }
}
