<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consentimento (ADR 0016 §5): trilha append-only de opt-in/opt-out de
     * marketing por (usuario_id, canal). O estado atual de um canal é a ÚLTIMA
     * linha — nada de flag booleana mutável (precisa provar quando consentiu e
     * quando revogou, Meta/LGPD). Por isso NÃO tem `updated_at`.
     */
    public function up()
    {
        Schema::create('consentimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->enum('canal', ['whatsapp', 'notificacoes']);
            $table->enum('acao', ['optin', 'optout']);
            $table->string('origem');
            $table->timestamp('created_at')->nullable();

            $table->index(['usuario_id', 'canal']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('consentimentos');
    }
};
