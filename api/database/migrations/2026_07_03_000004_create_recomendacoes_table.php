<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('recomendacoes', function (Blueprint $table) {
            $table->id();
            $table->enum('gatilho_tipo', ['produto', 'categoria', 'global']);
            $table->foreignId('gatilho_produto_id')->nullable()->constrained('produtos')->nullOnDelete();
            $table->foreignId('gatilho_categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->foreignId('produto_recomendado_id')->constrained('produtos');
            $table->integer('prioridade')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down()
    {
        Schema::dropIfExists('recomendacoes');
    }
};
