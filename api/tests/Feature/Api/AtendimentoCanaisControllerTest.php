<?php

it('canais atendimento retorna tres canais com destino normalizado', function () {
    $response = $this->getJson('/api/atendimentos/canais')
        ->assertOk()
        ->assertJsonStructure(['data' => [['tipo', 'label', 'valor', 'destino', 'badge']]]);

    $canais = collect($response->json('data'))->keyBy('tipo');

    expect($canais)->toHaveCount(3);

    // WhatsApp e telefone: destino só dígitos, com DDI 55.
    expect($canais['whatsapp']['destino'])->toMatch('/^55\d+$/');
    expect($canais['telefone']['destino'])->toMatch('/^55\d+$/');

    // E-mail: destino é o próprio endereço.
    expect($canais['email']['destino'])->toBe('atendimento@universaladesivos.com.br');
});

it('canais atendimento e publico', function () {
    // Sem autenticação — rota pública.
    $this->getJson('/api/atendimentos/canais')->assertOk();
});
