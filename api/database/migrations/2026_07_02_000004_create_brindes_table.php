<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('brindes', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->enum('condicao_tipo', ['valor_total', 'valor_categoria', 'produto_gatilho']);
            $table->decimal('condicao_valor', 10, 2)->nullable();
            $table->foreignId('condicao_categoria_id')->nullable()->constrained('categorias')->nullOnDelete();
            $table->foreignId('condicao_produto_id')->nullable()->constrained('produtos')->nullOnDelete();
            $table->unsignedInteger('condicao_quantidade')->nullable();
            $table->foreignId('brinde_produto_id')->constrained('produtos');
            $table->unsignedInteger('brinde_quantidade')->default(1);
            $table->enum('publico', ['convidado', 'logado', 'ambos']);
            $table->unsignedInteger('limite_total')->nullable();
            $table->unsignedInteger('limite_por_cliente')->nullable();
            $table->integer('prioridade')->default(0);
            $table->boolean('ativo')->default(true);
            $table->date('validade')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down()
    {
        Schema::dropIfExists('brindes');
    }
};
