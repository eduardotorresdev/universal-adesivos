<?php

/*
|--------------------------------------------------------------------------
| Programa de testadores do novo app (/novo-app)
|--------------------------------------------------------------------------
|
| O teste fechado da Play Console usa como lista de testadores um Google Group
| público ("qualquer pessoa pode participar"): quem se inscreve no site entra no
| grupo, ativa o acesso de testador (opt-in) e baixa o app pela loja. Os links
| dos passos saem daqui (App\Support\NovoApp).
|
| - google_group_url: página do grupo (público, sem segredo: default no código).
| - play_package: package Android; gera os links de opt-in e da loja.
| - testflight_url: link público do TestFlight. Vazio = iPhone "em breve".
|
*/

return [
    'google_group_url' => env('NOVO_APP_GOOGLE_GROUP_URL') ?: 'https://groups.google.com/g/testadores-universal-adesivos',
    'play_package' => env('NOVO_APP_PLAY_PACKAGE') ?: 'com.universaladesivos.app',
    'testflight_url' => env('NOVO_APP_TESTFLIGHT_URL') ?: null,
];
