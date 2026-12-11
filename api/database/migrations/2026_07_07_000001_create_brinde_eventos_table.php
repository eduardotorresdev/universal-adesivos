<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Espelha `recomendacao_eventos`, mas SEM o tipo `conversao`: a conversão do
        // brinde é reconciliada de `brinde_resgates` na leitura de métricas (#95, adendo
        // ADR 0011), então o schema guarda só o topo do funil e não mente com um evento
        // `conversao` duplicado.
        Schema::create('brinde_eventos', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['disparo', 'servida', 'vista']);
            $table->foreignId('brinde_id')->nullable()->constrained('brindes')->nullOnDelete();
            $table->foreignId('produto_brinde_id')->nullable()->constrained('produtos')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->string('device_id', 191)->nullable();
            $table->foreignId('carrinho_id')->nullable()->constrained('carrinhos')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['carrinho_id', 'tipo']);
            $table->index(['device_id', 'tipo', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('brinde_eventos');
    }
};
