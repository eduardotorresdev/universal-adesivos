<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preferências coletadas no onboarding do app: categorias de interesse e a
     * intenção de opt-in de WhatsApp. Append-only (uma linha por resposta, como
     * `consentimentos`): o estado atual é a última linha por usuário/aparelho.
     * Convidado entra só com `dispositivo_id`; o consentimento legal do Cliente
     * continua sendo a trilha de `consentimentos`.
     */
    public function up()
    {
        Schema::create('preferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $table->string('dispositivo_id', 64)->nullable();
            $table->json('categoria_ids');
            $table->boolean('optin_whatsapp')->default(false);
            $table->string('origem');
            $table->timestamp('created_at')->nullable();

            $table->index('usuario_id');
            $table->index('dispositivo_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('preferencias');
    }
};
