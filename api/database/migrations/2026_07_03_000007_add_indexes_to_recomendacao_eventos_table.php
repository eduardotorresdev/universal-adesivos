<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('recomendacao_eventos', function (Blueprint $table) {
            $table->index(['carrinho_id', 'tipo']);
            $table->index(['device_id', 'tipo', 'created_at']);
        });
    }

    public function down()
    {
        Schema::table('recomendacao_eventos', function (Blueprint $table) {
            $table->dropIndex(['carrinho_id', 'tipo']);
            $table->dropIndex(['device_id', 'tipo', 'created_at']);
        });
    }
};
