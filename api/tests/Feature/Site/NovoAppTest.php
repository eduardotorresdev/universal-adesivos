<?php

it('serve /novo-app com o form, o destaque do e-mail Google e os passos', function () {
    config([
        'novoapp.google_group_url' => 'https://groups.google.com/g/ua-testadores',
        'novoapp.testflight_url' => null,
    ]);

    $this->withoutVite()
        ->get('/novo-app')
        ->assertOk()
        ->assertSee('Seja um dos primeiros a testar o novo app da Universal Adesivos')
        ->assertSee('Use o mesmo e-mail da conta Google do seu celular Android.')
        ->assertSee('name="website"', false)
        ->assertSee('name="consentimento"', false)
        ->assertSee(route('privacidade'), false)
        ->assertSee('https://groups.google.com/g/ua-testadores', false)
        ->assertSee('https://play.google.com/apps/testing/com.universaladesivos.app', false)
        ->assertSee('https://play.google.com/store/apps/details?id=com.universaladesivos.app', false)
        ->assertSee('<meta property="og:title" content="Teste o novo app da Universal Adesivos" />', false)
        ->assertSee('A versão para iOS chega em breve.');
});

it('mostra a escolha de iPhone quando há TestFlight configurado', function () {
    config(['novoapp.testflight_url' => 'https://testflight.apple.com/join/ABC123']);

    $this->withoutVite()
        ->get('/novo-app')
        ->assertOk()
        ->assertSee('value="ios"', false)
        ->assertSee('https://testflight.apple.com/join/ABC123', false)
        ->assertDontSee('A versão para iOS chega em breve.');
});
