<?php

namespace App\Support;

/**
 * Passos de entrada no teste do novo app, por plataforma. Fonte única da página
 * /novo-app, da resposta de POST /api/testadores e do e-mail ao lead.
 */
class NovoApp
{
    public static function iosDisponivel(): bool
    {
        return filled(config('novoapp.testflight_url'));
    }

    public static function links(): array
    {
        $package = config('novoapp.play_package');

        return [
            'grupo' => config('novoapp.google_group_url'),
            'optin' => "https://play.google.com/apps/testing/{$package}",
            'loja' => "https://play.google.com/store/apps/details?id={$package}",
            'testflight' => config('novoapp.testflight_url'),
        ];
    }

    /**
     * @return array<int, array{ordem: int, chave: string, titulo: string, descricao: string, acao: string, url: ?string}>
     */
    public static function passos(string $plataforma = 'android'): array
    {
        $links = self::links();

        if ($plataforma === 'ios') {
            return [[
                'ordem' => 1,
                'chave' => 'testflight',
                'titulo' => 'Instale pelo TestFlight',
                'descricao' => 'Abra o link no iPhone, instale o app TestFlight da Apple se ainda não tiver e toque em "Aceitar" e depois em "Instalar".',
                'acao' => 'Abrir no TestFlight',
                'url' => $links['testflight'],
            ]];
        }

        return [
            [
                'ordem' => 1,
                'chave' => 'grupo',
                'titulo' => 'Entre no grupo de testadores',
                'descricao' => 'Abra o grupo com a mesma conta Google do celular e clique em "Participar do grupo".',
                'acao' => 'Entrar no grupo de testadores',
                'url' => $links['grupo'],
            ],
            [
                'ordem' => 2,
                'chave' => 'optin',
                'titulo' => 'Ative o acesso de testador',
                'descricao' => 'Na página do Google Play, toque em "Torne-se um testador". Quando aparecer "Você é um testador", está pronto.',
                'acao' => 'Ativar acesso de testador',
                'url' => $links['optin'],
            ],
            [
                'ordem' => 3,
                'chave' => 'loja',
                'titulo' => 'Baixe o app',
                'descricao' => 'Instale o app da Universal Adesivos pela Play Store, no celular com essa conta Google.',
                'acao' => 'Baixar o app',
                'url' => $links['loja'],
            ],
        ];
    }
}
