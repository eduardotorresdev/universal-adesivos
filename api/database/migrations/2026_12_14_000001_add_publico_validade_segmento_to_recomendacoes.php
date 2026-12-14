<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recomendação com validade, público e segmento (#121), nos moldes do brinde.
 * Sem cascade no segmento: o destroy do segmento dá 409 enquanto houver regra vinculada.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('recomendacoes', function (Blueprint $table) {
            $table->enum('publico', ['convidado', 'logado', 'ambos'])->default('ambos')->after('ativo');
            $table->date('validade')->nullable()->after('publico');
            $table->foreignId('segmento_id')->nullable()->after('validade')->constrained('segmentos');
        });
    }

    public function down()
    {
        Schema::table('recomendacoes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('segmento_id');
            $table->dropColumn(['publico', 'validade']);
        });
    }
};
