<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brinde restrito a um segmento (#122), como a recomendação (#121).
 * Sem cascade: o destroy do segmento dá 409 enquanto houver brinde vinculado.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('brindes', function (Blueprint $table) {
            $table->foreignId('segmento_id')->nullable()->after('publico')->constrained('segmentos');
        });
    }

    public function down()
    {
        Schema::table('brindes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('segmento_id');
        });
    }
};
