<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conta social (ADR 0004): vínculo entre um Cliente e a identidade dele num
     * provedor (Google; Apple depois). Uma identidade aponta para um só Cliente
     * (provedor+sub) e um Cliente tem no máximo uma conta por provedor.
     */
    public function up()
    {
        Schema::create('usuario_contas_sociais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->string('provedor', 20);
            $table->string('provedor_sub');
            $table->string('email_provedor')->nullable();
            $table->timestamps();

            $table->unique(['provedor', 'provedor_sub']);
            $table->unique(['usuario_id', 'provedor']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('usuario_contas_sociais');
    }
};
