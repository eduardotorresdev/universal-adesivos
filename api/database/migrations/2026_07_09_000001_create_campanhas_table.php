<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('campanhas', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->text('corpo');
            $table->string('imagem')->nullable();
            $table->string('link_produto')->nullable();
            $table->string('link_promocao')->nullable();
            // Cupom opcional carregado pela campanha (crédito determinístico na
            // atribuição — #137). nullOnDelete: remover o cupom não apaga a campanha.
            $table->foreignId('cupom_id')->nullable()->constrained('cupons')->nullOnDelete();
            // Canais de entrega (whatsapp/notificacoes) como lista JSON — cada
            // campanha dispara por um ou mais.
            $table->json('canais');
            $table->enum('alvo_modo', ['segmento', 'global', 'fora_de_segmento']);
            // Ids de Segmento quando alvo_modo=segmento; null/[] para global e
            // fora_de_segmento (que não dependem da entidade Segmento — ADR 0017).
            $table->json('alvo_segmentos')->nullable();
            $table->enum('agendamento_tipo', ['pontual', 'recorrente']);
            $table->dateTime('agendado_para')->nullable();
            // Recorrência é #138 — colunas só, sem lógica de agendamento ainda.
            $table->string('cadencia')->nullable();
            $table->dateTime('janela_inicio')->nullable();
            $table->dateTime('janela_fim')->nullable();
            $table->string('status')->default('rascunho');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down()
    {
        Schema::dropIfExists('campanhas');
    }
};
