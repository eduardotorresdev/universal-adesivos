<?php

/*
|--------------------------------------------------------------------------
| Dados institucionais da empresa
|--------------------------------------------------------------------------
|
| Usados no rodapé do site e nas páginas de Política de Privacidade e Termos
| de Uso (exigidas pelas lojas de apps). Fonte: comprovante de inscrição no
| CNPJ (Receita Federal); encarregado (DPO) informado pela empresa.
|
*/

return [
    'razao_social' => env('EMPRESA_RAZAO_SOCIAL', 'Universal Adesivos LTDA'),
    'nome_fantasia' => env('EMPRESA_NOME_FANTASIA', 'Universal Adesivos'),
    'cnpj' => env('EMPRESA_CNPJ', '07.202.384/0001-74'),
    'endereco' => env('EMPRESA_ENDERECO', 'Rua Pará, 791, Nova Imperatriz, Imperatriz/MA, CEP 65907-130'),
    'foro' => env('EMPRESA_FORO', 'Imperatriz/MA'),
    'email_atendimento' => env('EMPRESA_EMAIL_ATENDIMENTO', 'atendimento@universaladesivos.com.br'),
    'dpo_nome' => env('EMPRESA_DPO_NOME', 'Gilvan Silva Costa'),
    'dpo_email' => env('EMPRESA_DPO_EMAIL', 'contato@universaladesivos.com.br'),

    // Canais de atendimento: fonte única do site (/atendimento, rodapé) e da API
    // do app (GET /api/atendimentos/canais). `destino` é o valor normalizado para
    // o deep link: WhatsApp e telefone só dígitos com DDI 55; e-mail o endereço.
    'canais' => [
        [
            'tipo' => 'whatsapp',
            'label' => 'WhatsApp',
            'valor' => '(99) 99123-6976',
            'destino' => '5599991236976',
            'badge' => 'MAIS RÁPIDO',
        ],
        [
            'tipo' => 'telefone',
            'label' => 'Telefone',
            'valor' => '(99) 3525-5767',
            'destino' => '559935255767',
            'badge' => null,
        ],
        [
            'tipo' => 'email',
            'label' => 'E-mail',
            'valor' => 'atendimento@universaladesivos.com.br',
            'destino' => 'atendimento@universaladesivos.com.br',
            'badge' => null,
        ],
    ],

    // Data de vigência dos textos legais: atualize ao alterar a política/termos.
    'vigencia_privacidade' => '2026-10-02',
    'vigencia_termos' => '2026-10-02',
];
