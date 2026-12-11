<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('carrinho_itens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('carrinho_id')->constrained('carrinhos')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos');
            // Embalagem escolhida. O id rotaciona a cada edição do produto
            // (ProdutosController::update deleta+recria as embalagens), por isso o
            // snapshot leve abaixo sustenta o remapeamento por valor na reconciliação.
            $table->foreignId('quantidade_produto_id')->constrained('quantidade_produtos');
            $table->unsignedInteger('quantidade');
            // Snapshot leve da embalagem escolhida (sobrevive à rotação de id):
            $table->unsignedInteger('quantidade_embalagem');
            $table->foreignId('quantidade_tipo_id')->constrained('quantidade_tipos');
            $table->timestamps();

            $table->unique(['carrinho_id', 'produto_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('carrinho_itens');
    }
};
