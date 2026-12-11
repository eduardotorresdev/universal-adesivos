<?php

use App\Models\Pedido;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

// O e-mail aos admins é efeito colateral depois do commit: se o SMTP falhar, o
// pedido já existe — devolver 500 faz o cliente reenviar e duplicar o pedido.
it('pedido_criado_responde_ok_mesmo_se_o_email_aos_admins_falhar', function () {
    createAdminRecipient();
    Mail::shouldReceive('bcc->send')->andThrow(new TransportException('SMTP fora'));
    $catalog = makeCatalogProduct();

    $this->postJson('/api/pedidos', [
        'nome' => 'Cliente Teste',
        'telefone' => '(85) 99999-9999',
        'produtos' => [[
            'id' => $catalog['produto']->id,
            'quantidade' => 1,
            'quantidade_produto' => ['id' => $catalog['quantidades']->first()->id],
        ]],
    ])->assertOk()->assertJsonStructure(['id']);

    expect(Pedido::count())->toBe(1);
});
