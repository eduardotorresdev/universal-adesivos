<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('produto_filtro_opcoes', function (Blueprint $table) {
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->foreignId('filtro_opcao_id')->constrained('filtro_opcoes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['produto_id', 'filtro_opcao_id']);
            $table->index(['filtro_opcao_id', 'produto_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('produto_filtro_opcoes');
    }
};
