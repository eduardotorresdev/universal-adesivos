<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('filtro_opcoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filtro_id')->constrained('filtros')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('filtro_opcoes')->nullOnDelete();
            $table->string('slug');
            $table->string('label');
            $table->string('valor')->nullable();
            $table->unsignedSmallInteger('ano_inicio')->nullable();
            $table->unsignedSmallInteger('ano_fim')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['filtro_id', 'slug']);
            $table->index('filtro_id');
            $table->index('parent_id');
            $table->index(['ano_inicio', 'ano_fim']);
            $table->index('is_active');
        });
    }

    public function down()
    {
        Schema::dropIfExists('filtro_opcoes');
    }
};
