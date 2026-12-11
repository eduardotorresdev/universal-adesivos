<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class AtendimentoCanaisController extends Controller
{
    /**
     * Canais de atendimento da loja (config/empresa.php, os mesmos do site).
     *
     * `destino` é o valor normalizado para o deep link: WhatsApp e telefone
     * apenas dígitos com DDI 55; e-mail permanece o próprio endereço.
     */
    public function index()
    {
        return response()->json(['data' => config('empresa.canais')]);
    }
}
