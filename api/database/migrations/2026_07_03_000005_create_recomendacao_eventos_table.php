<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('recomendacao_eventos', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['disparo', 'servida', 'vista', 'conversao']);
            $table->foreignId('recomendacao_id')->nullable()->constrained('recomendacoes')->nullOnDelete();
            $table->foreignId('produto_recomendado_id')->nullable()->constrained('produtos')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('device_id')->nullable();
            $table->foreignId('carrinho_id')->nullable()->constrained('carrinhos')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('recomendacao_eventos');
    }
};
