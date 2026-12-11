<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categoria exclusiva de um Segmento (#181). O gate continua por produto (ADR 0015,
 * pivot `produto_segmento`); este vínculo só registra a intenção "a categoria inteira
 * é deste segmento", para que produto novo/movido para ela já nasça exclusivo.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('categoria_segmento', function (Blueprint $table) {
            $table->foreignId('categoria_id')->constrained('categorias')->cascadeOnDelete();
            $table->foreignId('segmento_id')->constrained('segmentos')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segmento_id', 'categoria_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('categoria_segmento');
    }
};
