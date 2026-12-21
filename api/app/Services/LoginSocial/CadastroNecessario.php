<?php

namespace App\Services\LoginSocial;

/** Login social de um e-mail sem Cliente: o app abre o cadastro da loja já com o e-mail (e o nome, no Google). */
final class CadastroNecessario
{
    // O app antigo (sem a tela de cadastro) só mostra esta mensagem: precisa fazer sentido sem o formulário.
    const MENSAGEM = 'Ainda não há cadastro com este e-mail. Cadastre a sua loja em universaladesivos.com.br/cadastro ou atualize o app.';

    public function __construct(public readonly string $email, public readonly string $nome)
    {
    }
}
