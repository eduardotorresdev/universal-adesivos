<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Interesses do onboarding passam a ser os tipos de produto do filtro do
     * catálogo (slugs de `filtro_opcoes` do filtro `tipo_produto`), não as
     * categorias granulares. `categoria_ids` fica só para respostas antigas.
     */
    public function up()
    {
        Schema::table('preferencias', function (Blueprint $table) {
            $table->json('interesses')->nullable()->after('categoria_ids');
        });
    }

    public function down()
    {
        Schema::table('preferencias', function (Blueprint $table) {
            $table->dropColumn('interesses');
        });
    }
};
