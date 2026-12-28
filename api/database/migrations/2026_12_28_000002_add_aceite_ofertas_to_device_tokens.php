<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aceite de "Ofertas por notificação" por aparelho (há aparelho sem login). Nulo = não aceitou:
     * quem já está na tabela deixa de receber campanha até ligar o interruptor no app.
     */
    public function up()
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->timestamp('aceite_ofertas_em')->nullable()->after('plataforma');
        });
    }

    public function down()
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropColumn('aceite_ofertas_em');
        });
    }
};
