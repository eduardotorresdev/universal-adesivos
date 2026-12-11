<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leads da autoinscrição de testadores do app (/novo-app). Um registro por
     * e-mail (a conta Google do celular): reinscrever atualiza a mesma linha.
     * `whatsapp` é só dígitos com DDI 55 (App\Support\Telefone); `origem`/`utm_*`
     * guardam a primeira atribuição (first touch).
     */
    public function up()
    {
        Schema::create('testadores', function (Blueprint $table) {
            $table->id();
            $table->string('nome');
            $table->string('email')->unique();
            $table->string('whatsapp', 20)->nullable();
            $table->string('plataforma', 10)->default('android');
            $table->timestamp('consentimento_em');
            $table->string('origem', 100)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('testadores');
    }
};
