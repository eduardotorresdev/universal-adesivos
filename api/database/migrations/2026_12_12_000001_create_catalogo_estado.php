<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marcas persistidas da migração da árvore (ADR 0022): `arvore_migrada` e `arvore_finalizada`. */
return new class extends Migration
{
    public function up()
    {
        Schema::create('catalogo_estado', function (Blueprint $table) {
            $table->string('chave', 60)->primary();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('catalogo_estado');
    }
};
