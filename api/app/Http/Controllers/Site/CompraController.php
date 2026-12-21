<?php

namespace App\Http\Controllers\Site;

use App\Actions\Feedback;
use App\Http\Controllers\Controller;
use App\Support\Preco;

class CompraController extends Controller
{
    public function index()
    {
        // Trava de preço ligada: sem cadastro aprovado não há compra (a API recusa o pedido de qualquer forma).
        if (! Preco::vePreco(auth()->user())) {
            if (auth()->guest()) {
                return redirect()->route('login', ['voltar' => url('minha-compra')]);
            }
            Feedback::create('Os preços e os pedidos ficam liberados assim que o seu cadastro for aprovado. A resposta chega por e-mail.', 'error');

            return redirect()->route('home');
        }

        return view('site.compra');
    }
}
