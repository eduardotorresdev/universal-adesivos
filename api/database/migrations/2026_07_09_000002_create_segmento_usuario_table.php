<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('segmento_usuario', function (Blueprint $table) {
            $table->foreignId('segmento_id')->constrained('segmentos')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segmento_id', 'usuario_id']);
            $table->index(['usuario_id', 'segmento_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('segmento_usuario');
    }
};
