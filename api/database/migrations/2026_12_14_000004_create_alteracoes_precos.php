<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log do preço em massa do CMS (#166): um lote por alteração e, por embalagem alterada, o preço e o
 * riscado de antes e de depois. Guarda o que um "Desfazer" futuro precisa. Aditiva.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('alteracoes_precos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->string('modo', 20);
            $table->double('valor', 10, 2);
            $table->string('embalagem', 30);
            $table->boolean('riscado');
            $table->json('selecao');
            $table->unsignedInteger('produtos');
            $table->timestamps();
        });

        Schema::create('alteracoes_precos_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alteracao_preco_id')->index();
            $table->unsignedBigInteger('quantidade_produto_id');
            $table->unsignedBigInteger('produto_id');
            $table->double('price_antes', 8, 2);
            $table->double('prev_price_antes', 8, 2)->nullable();
            $table->double('price_depois', 8, 2);
            $table->double('prev_price_depois', 8, 2)->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('alteracoes_precos_itens');
        Schema::dropIfExists('alteracoes_precos');
    }
};
