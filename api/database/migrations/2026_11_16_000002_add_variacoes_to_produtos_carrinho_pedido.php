<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Variações de produto (#180, ADR 0019).
 *
 * - `produtos.variacoes`: grupos de opção do produto, ex.
 *   [{"nome":"Modelo","valores":["KS","ES"]},{"nome":"Cor","valores":["Azul","Preto"]}].
 * - `carrinho_itens.variacoes` / `pedido_produtos.variacoes`: o detalhamento da
 *   quantidade da linha por combinação, ex.
 *   [{"opcoes":["KS","Azul"],"quantidade":2},{"opcoes":["ES","Preto"],"quantidade":1}].
 *   A linha continua única por produto (a chave do carrinho não muda) e
 *   `quantidade` é a soma do detalhamento.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (['produtos', 'carrinho_itens', 'pedido_produtos'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->json('variacoes')->nullable();
            });
        }
    }

    public function down()
    {
        foreach (['produtos', 'carrinho_itens', 'pedido_produtos'] as $tabela) {
            Schema::table($tabela, function (Blueprint $table) {
                $table->dropColumn('variacoes');
            });
        }
    }
};
