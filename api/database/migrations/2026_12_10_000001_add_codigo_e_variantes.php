<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0022, fase 2: `produtos.codigo` (código próprio do Gilvan; opcional, NÃO único, só índice
 * de busca), `produtos.variantes` (JSON: versão + cor nome/hex) e o snapshot do código no item
 * do pedido. A variante do pedido vai dentro de `pedido_produtos.variacoes` (chave `variante`).
 * MySQL 5.7: nada de índice funcional nem coluna gerada.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('produtos', function (Blueprint $table) {
            $table->string('codigo', 30)->nullable()->index();
            $table->json('variantes')->nullable();
        });

        Schema::table('pedido_produtos', function (Blueprint $table) {
            $table->string('codigo', 30)->nullable();
        });
    }

    public function down()
    {
        Schema::table('pedido_produtos', function (Blueprint $table) {
            $table->dropColumn('codigo');
        });

        Schema::table('produtos', function (Blueprint $table) {
            $table->dropIndex(['codigo']);
            $table->dropColumn(['codigo', 'variantes']);
        });
    }
};
