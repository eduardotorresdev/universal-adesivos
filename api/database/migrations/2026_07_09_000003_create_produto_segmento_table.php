<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('produto_segmento', function (Blueprint $table) {
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->foreignId('segmento_id')->constrained('segmentos')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['segmento_id', 'produto_id']);
            $table->index(['produto_id', 'segmento_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('produto_segmento');
    }
};
