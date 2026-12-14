<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Janela do limite por cliente (#154): `sempre` (a vida toda, regra de antes) ou `mes`
 * (mês corrente de Brasília). Aditiva: as regras existentes ficam em `sempre`.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('brindes', function (Blueprint $table) {
            $table->string('limite_por_cliente_periodo', 10)->default('sempre')->after('limite_por_cliente');
        });
    }

    public function down()
    {
        Schema::table('brindes', function (Blueprint $table) {
            $table->dropColumn('limite_por_cliente_periodo');
        });
    }
};
