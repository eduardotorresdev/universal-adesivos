<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            // Nullable: um token pode ser registrado antes do login (Contato/visitante)
            // e ser reassociado ao Cliente quando o mesmo token chega autenticado (ADR 0017).
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete();
            // O token do dispositivo é a chave de idempotência: um aparelho = uma linha.
            $table->string('token')->unique();
            $table->enum('plataforma', ['ios', 'android']);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('device_tokens');
    }
};
