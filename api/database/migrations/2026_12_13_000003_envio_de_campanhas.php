<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Envio das campanhas pelo canal "notificações no app" (#102, ADR 0023).
 * `campanha_envios` reserva cada aparelho antes de chamar a Expo: UNIQUE(campanha, aparelho)
 * garante que um aparelho recebe a mesma campanha no máximo uma vez.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('campanhas', function (Blueprint $table) {
            $table->dateTime('enviada_em')->nullable()->after('status');
            $table->unsignedInteger('envio_total')->default(0)->after('enviada_em');
            $table->unsignedInteger('envio_aceitos')->default(0)->after('envio_total');
            $table->unsignedInteger('envio_erros')->default(0)->after('envio_aceitos');
        });

        Schema::create('campanha_envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campanha_id')->constrained('campanhas')->cascadeOnDelete();
            // Nullable: o token apagado (DeviceNotRegistered) não apaga o histórico do envio.
            $table->foreignId('device_token_id')->nullable()->constrained('device_tokens')->nullOnDelete();
            $table->string('status', 16)->default('pendente'); // pendente | ok | erro
            $table->string('ticket_id')->nullable();
            $table->string('erro')->nullable();
            $table->dateTime('recibo_em')->nullable();
            $table->timestamps();

            $table->unique(['campanha_id', 'device_token_id']);
            $table->index(['status', 'recibo_em']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('campanha_envios');
        Schema::table('campanhas', function (Blueprint $table) {
            $table->dropColumn(['enviada_em', 'envio_total', 'envio_aceitos', 'envio_erros']);
        });
    }
};
