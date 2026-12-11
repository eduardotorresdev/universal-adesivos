<?php

/**
 * Google Play e App Store exigem URL pública de Política de Privacidade (e a
 * Apple, acesso a ela dentro do app). As páginas são estáticas e públicas; os
 * dados da empresa vêm de config/empresa.php.
 */
it('serve a política de privacidade publicamente, com os dados do controlador', function () {
    config([
        'empresa.razao_social' => 'Universal Adesivos LTDA',
        'empresa.cnpj' => '12.345.678/0001-90',
        'empresa.dpo_email' => 'dpo@universaladesivos.com.br',
    ]);

    $this->withoutVite()
        ->get('/privacidade')
        ->assertOk()
        ->assertSee('Política de Privacidade')
        ->assertSee('Universal Adesivos LTDA')
        ->assertSee('12.345.678/0001-90')
        ->assertSee('dpo@universaladesivos.com.br')
        ->assertSee('art. 18 da LGPD');
});

it('serve os termos de uso publicamente', function () {
    $this->withoutVite()
        ->get('/termos')
        ->assertOk()
        ->assertSee('Termos de Uso')
        ->assertSee('Direito de arrependimento')
        ->assertSee(route('privacidade'), false);
});

it('usa os dados do CNPJ e do encarregado (DPO) da empresa', function () {
    $this->withoutVite()
        ->get('/privacidade')
        ->assertOk()
        ->assertSee('07.202.384/0001-74')
        ->assertSee('Universal Adesivos LTDA')
        ->assertSee('Imperatriz/MA')
        ->assertSee('Gilvan Silva Costa')
        ->assertSee('contato@universaladesivos.com.br')
        ->assertDontSee('[PENDENTE');
});

it('mostra o rodapé com links institucionais e razão social/CNPJ nas páginas do site', function () {
    config([
        'empresa.razao_social' => 'Universal Adesivos LTDA',
        'empresa.cnpj' => '12.345.678/0001-90',
    ]);

    $this->withoutVite()
        ->get('/atendimento')
        ->assertOk()
        ->assertSee('class="footer"', false)
        ->assertSee(route('privacidade'), false)
        ->assertSee(route('termos'), false)
        ->assertSee(route('atendimento'), false)
        ->assertSee('Universal Adesivos LTDA · CNPJ 12.345.678/0001-90');
});

it('linka a exclusão de conta no rodapé, na política e nos termos', function () {
    foreach (['/atendimento', '/privacidade', '/termos'] as $pagina) {
        $this->withoutVite()
            ->get($pagina)
            ->assertOk()
            ->assertSee(route('exclusao-de-conta'), false);
    }
});

it('monta o sumário das páginas legais a partir das seções do próprio texto', function () {
    $this->withoutVite()
        ->get('/termos')
        ->assertOk()
        ->assertSee('Nesta página')
        ->assertSee('href="#pedidos"', false)
        ->assertSee('id="pedidos"', false)
        ->assertSee('href="#foro"', false);
});

it('mostra os canais de atendimento da config com deep links', function () {
    $this->withoutVite()
        ->get('/atendimento')
        ->assertOk()
        ->assertSee('Como podemos ajudar?')
        ->assertSee('https://wa.me/5599991236976?text=', false)
        ->assertSee('tel:+559935255767', false)
        ->assertSee('mailto:atendimento@universaladesivos.com.br', false)
        ->assertSee(route('privacidade'), false)
        ->assertSee(route('termos'), false);
});

it('usa a mesma fonte de canais no site e na API do app', function () {
    $this->getJson('/api/atendimentos/canais')
        ->assertOk()
        ->assertExactJson(['data' => config('empresa.canais')]);
});
