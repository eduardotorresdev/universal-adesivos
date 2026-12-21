<?php

use App\Mail\PedidoCriado;
use App\Models\Pedido;
use App\Models\Usuario;

// O e-mail vai para o admin: o nome curto (saudação) cortava "Motocenter Exemplo" em "Motocenter".
it('e-mail de pedido novo mostra o nome completo do cliente', function () {
    $convidado = (new Pedido)->forceFill(['id' => 1, 'nome' => 'Motocenter Exemplo Peças']);
    expect((new PedidoCriado($convidado))->render())->toContain('O cliente Motocenter Exemplo Peças acabou');

    $logado = (new Pedido)->forceFill(['id' => 2, 'nome' => 'Outro']);
    $logado->setRelation('Usuario', (new Usuario)->forceFill(['nome' => 'Loja Fictícia Duas Rodas']));
    expect((new PedidoCriado($logado))->render())->toContain('O cliente Loja Fictícia Duas Rodas acabou');
});
